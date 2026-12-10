<?php

namespace Database\Seeders;

use App\Domain\Academy\AcademyStarter;
use App\Domain\Admin\PlatformInstaller;
use App\Domain\Admin\StaffRole;
use App\Domain\Commerce\Address;
use App\Domain\Commerce\Autoship;
use App\Domain\Commerce\BooksCheckout;
use App\Domain\Commerce\CardDetails;
use App\Domain\Help\HelpStarter;
use App\Domain\Members\Member;
use App\Domain\Members\MemberRegistrar;
use App\Domain\Members\SponsorResolver;
use App\Domain\Shopify\ShopifyOrderSync;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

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

        app(AcademyStarter::class)->install(); // starter courses (wording TO BE CONFIRMED by CNG)
        app(HelpStarter::class)->install(); // starter help articles (wording TO BE CONFIRMED by CNG)

        if (! app()->environment('local')) {
            return;
        }

        // Local demo data: password "password", SMS codes appear in storage/logs.
        User::query()->where('email', config('cng.owner.email'))->update(['password' => bcrypt('password'), 'phone_verified_at' => now()]);

        $support = User::factory()->create(['name' => 'Demo Support', 'email' => 'support@cng.test', 'phone_e164' => '+15550100001', 'phone_verified_at' => now()]);
        $support->forceFill(['staff_role_id' => StaffRole::query()->where('slug', 'support')->value('id')])->save();

        $root = $sponsors->root();
        $first = $registrar->register(User::factory()->create(['name' => 'Jane Member', 'email' => 'jane@cng.test', 'email_verified_at' => now(), 'phone_e164' => '+15550100002', 'phone_verified_at' => now()]), $root, 'jane');

        $buy = function (Member $member, string $token = 'fake-ok'): void {
            $member->loadMissing('user');
            app(BooksCheckout::class)->buy($member, Address::fromArray(self::ADDRESS + ['name' => $member->user->name]), new CardDetails($token, 'visa', '4242', '12/30'), (string) Str::uuid());
        };

        // Jane: active, on auto-ship, with her own clothing orders this cycle.
        $buy($first);
        $first->refresh();
        $method = $first->defaultPaymentMethod();
        if ($method !== null && $first->openCycle() !== null) {
            app(Autoship::class)->start($first, Address::fromArray(self::ADDRESS + ['name' => 'Jane Member']), $method, $first->openCycle()->ends_on);
        }

        foreach ([['#1001', '120.00'], ['#1002', '95.50']] as $i => [$name, $amount]) {
            app(ShopifyOrderSync::class)->apply(['id' => 9000 + $i, 'name' => $name, 'email' => 'jane@cng.test', 'financial_status' => 'paid', 'created_at' => now()->toIso8601String(), 'current_subtotal_price' => $amount]);
        }
        app(ShopifyOrderSync::class)->apply(['id' => 9100, 'name' => '#1003', 'email' => 'walk-in@example.com', 'financial_status' => 'paid', 'created_at' => now()->toIso8601String(), 'current_subtotal_price' => '64.00']);

        foreach (range(1, 4) as $i) {
            $child = $registrar->register(User::factory()->create(['name' => "Team Member {$i}"]), $first);
            $buy($child);
            $child->refresh();
            $childMethod = $child->defaultPaymentMethod();
            if ($childMethod !== null && $child->openCycle() !== null) {
                app(Autoship::class)->start($child, Address::fromArray(self::ADDRESS + ['name' => "Team Member {$i}"]), $childMethod, $child->openCycle()->ends_on);
                app(ShopifyOrderSync::class)->apply(['id' => 9200 + $i, 'name' => '#12'.$i, 'email' => $child->user->email, 'financial_status' => 'paid', 'created_at' => now()->toIso8601String(), 'current_subtotal_price' => (string) (150 * $i).'.00']);
            }
            $registrar->register(User::factory()->create(['name' => "Level 2 Member {$i}"]), $child);
        }

        // A dormant member in their restart window (screen D4).
        $dormant = $registrar->register(User::factory()->create(['name' => 'Dana Dormant', 'email' => 'dormant@cng.test', 'phone_e164' => '+15550100003', 'phone_verified_at' => now()]), $first);
        $buy($dormant);
        $dormant->forceFill(['status' => Member::STATUS_DORMANT, 'dormant_at' => now()->subDays(12), 'restart_deadline' => now()->addDays(18)->toDateString()])->save();
        $dormant->cycles()->update(['closed_at' => now()->subDays(12)]);
    }

    private const ADDRESS = ['line1' => '1 Ocean Drive', 'line2' => '', 'city' => 'Miami', 'region' => 'FL', 'postal_code' => '33139', 'country' => 'US', 'phone' => ''];
}
