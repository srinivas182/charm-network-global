<?php

namespace Database\Seeders;

use App\Domain\Admin\PlatformInstaller;
use App\Domain\Admin\StaffRole;
use App\Domain\Members\MemberRegistrar;
use App\Domain\Members\SponsorResolver;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(PlatformInstaller $installer, MemberRegistrar $registrar, SponsorResolver $sponsors): void
    {
        $this->call(CompPlanSeeder::class);

        $installer->installRoot(
            (string) config('cng.owner.name'),
            (string) config('cng.owner.email'),
            '+15550103333',
            (int) config('cng.root_member_id'),
        );

        if (! app()->environment('local')) {
            return;
        }

        // Local demo data: password "password", SMS codes appear in storage/logs.
        User::query()->where('email', config('cng.owner.email'))->update(['password' => bcrypt('password'), 'phone_verified_at' => now()]);

        $support = User::factory()->create(['name' => 'Demo Support', 'email' => 'support@cng.test', 'phone_e164' => '+15550100001', 'phone_verified_at' => now()]);
        $support->forceFill(['staff_role_id' => StaffRole::query()->where('slug', 'support')->value('id')])->save();

        $root = $sponsors->root();
        $first = $registrar->register(User::factory()->create(['name' => 'Jane Member', 'email' => 'jane@cng.test', 'phone_e164' => '+15550100002', 'phone_verified_at' => now()]), $root, 'jane');

        foreach (range(1, 4) as $i) {
            $child = $registrar->register(User::factory()->create(['name' => "Team Member {$i}"]), $first);
            $registrar->register(User::factory()->create(['name' => "Level 2 Member {$i}"]), $child);
        }
    }
}
