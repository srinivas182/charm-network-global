<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Members\Member;
use App\Domain\Members\SponsorResolver;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Generates a large test network for load and performance testing (QA-24):
 *   php artisan cng:seed-network --members=100000
 *
 * Each new member joins under a random existing member, which produces a
 * realistic mix of wide and deep teams. Refuses to run in production.
 */
final class SeedNetwork extends Command
{
    protected $signature = 'cng:seed-network {--members=100000} {--seed=42} {--chunk=1000}';

    protected $description = 'Create a large test genealogy under the root member (never in production)';

    public function handle(SponsorResolver $sponsors): int
    {
        if (app()->isProduction()) {
            $this->error('Refusing to generate test members in production.');

            return self::FAILURE;
        }

        $total = max(1, (int) $this->option('members'));
        $chunk = max(100, (int) $this->option('chunk'));
        // Deterministic test data (same seed → same tree); not used for anything secret.
        $random = new Randomizer(new Mt19937((int) $this->option('seed')));

        $root = $sponsors->root();
        $nextId = (int) Member::query()->max('id') + 1;
        $nextUserId = (int) DB::table('users')->max('id') + 1;
        $password = Hash::make('password');
        $now = now()->toDateTimeString();

        /** @var array<int, list<int>> $ancestors member id => ancestor ids (nearest first, excluding self) */
        $ancestors = [$root->id => []];
        $ids = [$root->id];
        $deepest = 0;

        $bar = $this->output->createProgressBar($total);

        for ($done = 0; $done < $total; $done += $chunk) {
            $users = $members = $closure = [];

            for ($i = 0; $i < min($chunk, $total - $done); $i++) {
                $id = $nextId++;
                $userId = $nextUserId++;
                $sponsor = $ids[$random->getInt(0, count($ids) - 1)];
                $line = [$sponsor, ...$ancestors[$sponsor]];

                $users[] = ['id' => $userId, 'name' => "Test Member {$id}", 'email' => "member{$id}@network.test", 'password' => $password, 'email_verified_at' => $now, 'created_at' => $now, 'updated_at' => $now];
                $status = $random->getInt(1, 100);
                $members[] = [
                    'id' => $id, 'user_id' => $userId, 'sponsor_id' => $sponsor,
                    'status' => $status <= 85 ? Member::STATUS_ACTIVE : ($status <= 95 ? Member::STATUS_DORMANT : Member::STATUS_PENDING),
                    'joined_at' => $now, 'created_at' => $now, 'updated_at' => $now,
                ];

                $closure[] = ['ancestor_id' => $id, 'descendant_id' => $id, 'depth' => 0];
                foreach ($line as $depth => $ancestorId) {
                    $closure[] = ['ancestor_id' => $ancestorId, 'descendant_id' => $id, 'depth' => $depth + 1];
                }

                $ancestors[$id] = $line;
                $deepest = max($deepest, count($line));
                $ids[] = $id;
            }

            DB::transaction(function () use ($users, $members, $closure): void {
                DB::table('users')->insert($users);
                DB::table('members')->insert($members);
                foreach (array_chunk($closure, 2000) as $rows) {
                    DB::table('genealogy_closure')->insert($rows);
                }
            });

            $bar->advance(count($members));
        }

        $bar->finish();
        $this->newLine();
        $this->info("Created {$total} members under {$root->id}. Deepest member is {$deepest} levels down.");

        return self::SUCCESS;
    }
}
