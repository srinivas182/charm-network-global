<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Admin\StaffRole;
use App\Domain\Members\Import\MemberImport;
use App\Models\User;
use Illuminate\Console\Command;

/**
 * Cut-over: php artisan cng:import-members members.csv            (check only, writes nothing)
 *           php artisan cng:import-members members.csv --commit   (imports if the whole file is clean)
 * Columns: legacy_id, sponsor_legacy_id, name, email, mobile, username, joined_on, status
 */
final class ImportMembers extends Command
{
    protected $signature = 'cng:import-members {file} {--commit : Write the members (otherwise only check)} {--invite : Email each member a link to set their password} {--map= : Where to write the legacy id to member number CSV}';

    protected $description = 'Check, then import, distributors from CNG\'s earlier system';

    public function handle(MemberImport $import): int
    {
        $file = (string) $this->argument('file');
        $result = $import->check($file);

        if ($result['errors'] !== []) {
            $this->table(['Line', 'Problem'], array_map(fn (array $e): array => [$e['line'], $e['message']], array_slice($result['errors'], 0, 200)));
            $this->error(count($result['errors']).' problem(s). Nothing was imported. Fix the file and run the check again.');

            return self::FAILURE;
        }

        $this->info(count($result['rows']).' row(s) checked: every sponsor exists, no duplicates, no loops.');

        if (! $this->option('commit')) {
            $this->line('Check only. Run again with --commit to import.');

            return self::SUCCESS;
        }

        $owner = User::query()->whereHas('staffRole', fn ($q) => $q->where('slug', StaffRole::OWNER))->first();

        if ($owner === null) {
            $this->error('Install the platform (cng:install) before importing.');

            return self::FAILURE;
        }

        $map = $import->import($result['rows'], $owner, (string) hash_file('sha256', $file), (bool) $this->option('invite'));
        $mapPath = (string) ($this->option('map') ?: storage_path('app/import-map-'.now()->format('YmdHis').'.csv'));
        $out = fopen($mapPath, 'w');

        if ($out !== false) {
            fputcsv($out, ['legacy_id', 'member_number'], escape: '');
            foreach ($map as $legacy => $id) {
                fputcsv($out, [$legacy, $id], escape: '');
            }
            fclose($out);
        }

        $this->info(count($map)." member(s) imported. Old-to-new numbers: {$mapPath}");

        return self::SUCCESS;
    }
}
