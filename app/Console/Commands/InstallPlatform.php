<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Academy\AcademyStarter;
use App\Domain\Admin\PlatformInstaller;
use App\Domain\Help\HelpStarter;
use App\Domain\Security\PhoneNumber;
use Database\Seeders\CompPlanSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Password;

/**
 * First-time setup on CNG's server:
 *   php artisan cng:install --email=william@charmnetworkglobal.com --phone="+1 855 332 4276"
 * Creates staff roles, plan v30 and root member 3333 (the Owner), then emails a
 * link to set the Owner's password. Safe to run again.
 */
final class InstallPlatform extends Command
{
    protected $signature = 'cng:install {--name=} {--email=} {--phone=}';

    protected $description = 'Create staff roles, comp plan v30 and the root member (3333) owned by the Owner';

    public function handle(PlatformInstaller $installer): int
    {
        $name = (string) ($this->option('name') ?: config('cng.owner.name'));
        $email = (string) ($this->option('email') ?: config('cng.owner.email'));
        $phoneInput = $this->option('phone') ?: config('cng.owner.phone');
        $phone = is_string($phoneInput) && $phoneInput !== '' ? PhoneNumber::normalise($phoneInput) : null;

        if (is_string($phoneInput) && $phoneInput !== '' && $phone === null) {
            $this->error('The phone number is not valid. Include the country code, e.g. +1 555 123 4567.');

            return self::FAILURE;
        }

        $this->call('db:seed', ['--class' => CompPlanSeeder::class, '--force' => true]);
        $root = $installer->installRoot($name, $email, $phone, (int) config('cng.root_member_id'));
        app(AcademyStarter::class)->install(); // starter Academy courses for CNG to review
        app(HelpStarter::class)->install(); // starter help articles for CNG to review

        $this->info("Root member {$root->id} belongs to {$email} (Owner).");

        if (! app()->environment('local', 'testing')) {
            Password::sendResetLink(['email' => strtolower($email)]);
            $this->info('A link to set the Owner password has been emailed.');
        }

        return self::SUCCESS;
    }
}
