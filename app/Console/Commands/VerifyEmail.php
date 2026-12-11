<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Console\Command;

/**
 * Server-side email confirmation for staff, e.g. the Owner before an email service is set up:
 *   /opt/cng/dc exec app php artisan cng:verify-email admin@example.com --reason="Owner's own address"
 * Audited; only staff accounts (members confirm through the email link).
 */
final class VerifyEmail extends Command
{
    protected $signature = 'cng:verify-email {email : The staff member\'s email} {--reason= : Why it is confirmed this way}';

    protected $description = 'Mark a staff account\'s email address as confirmed (audited)';

    public function handle(AuditLogger $audit): int
    {
        $user = User::query()->where('email', (string) $this->argument('email'))->first();

        if ($user === null) {
            $this->error('No account with that email.');

            return self::FAILURE;
        }

        if (! $user->isStaff()) {
            $this->error('Only staff accounts can be confirmed this way. Members confirm through the email link.');

            return self::FAILURE;
        }

        if ($user->hasVerifiedEmail()) {
            $this->line('Already confirmed.');

            return self::SUCCESS;
        }

        $user->markEmailAsVerified();
        $reason = (string) ($this->option('reason') ?: 'Confirmed on the server by an administrator');
        $audit->record('user.email_verified_on_server', $user, $reason, ['email' => $user->email]);
        $this->info("Email confirmed for {$user->name}.");

        return self::SUCCESS;
    }
}
