<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

/**
 * QA-24 load test: signed-in sessions for k6, so member pages can be loaded without SMS codes.
 * Refuses to run in production. Writes "cookie-name=value" lines for tests/load/qa24.js.
 */
final class MakeLoadTestSessions extends Command
{
    protected $signature = 'cng:load-sessions {--count=500} {--out=storage/app/load-sessions.txt}';

    protected $description = 'Create signed-in sessions for the load test (never in production)';

    public function handle(): int
    {
        if (app()->isProduction()) {
            $this->error('Refusing to create test sessions in production.');

            return self::FAILURE;
        }

        $users = User::query()->whereHas('member', fn ($q) => $q->where('status', 'active'))->whereNull('staff_role_id')
            ->inRandomOrder()->limit((int) $this->option('count'))->get();
        $cookie = (string) config('session.cookie');
        $guardKey = Auth::guard('web')->getName();
        $lines = [];

        foreach ($users as $user) {
            $session = app('session')->driver();
            $session->setId(Str::random(40));
            $session->start();
            $session->put($guardKey, $user->id);
            $session->put('_token', Str::random(40));
            $session->save();
            $value = Crypt::encrypt(CookieValuePrefix::create($cookie, Crypt::getKey()).$session->getId(), false);
            $lines[] = $cookie.'='.$value;
        }

        $path = base_path((string) $this->option('out'));
        file_put_contents($path, implode("\n", $lines)."\n");
        $this->info(count($lines)." session(s) written to {$path}. Delete the file after the test.");

        return self::SUCCESS;
    }
}
