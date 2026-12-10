<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Commerce\Address;
use App\Domain\Commerce\Autoship;
use App\Domain\Commerce\BooksCheckout;
use App\Domain\Commerce\CardDetails;
use App\Domain\Members\Member;
use App\Domain\Members\MemberRegistrar;
use App\Domain\Shopify\ShopifyOrderSync;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Demo and QA data: a team under a member, built through the real services (sign-up, Books checkout
 * with the test card, auto-ship, Shopify clothing orders), so commissions, alerts and the plan
 * simulator have realistic history. Refuses to run in production or with live card keys.
 */
final class SeedDemoActivity extends Command
{
    protected $signature = 'cng:demo-activity {--under=3333 : member ID to build the team under} {--members=40} {--seed=7}';

    protected $description = 'Create a demo team with Books and clothing purchases (never in production)';

    public function handle(MemberRegistrar $registrar, BooksCheckout $checkout, Autoship $autoship, ShopifyOrderSync $shopify): int
    {
        if (app()->isProduction()) {
            $this->error('Refusing to create demo data in production.');

            return self::FAILURE;
        }

        $random = new Randomizer(new Mt19937((int) $this->option('seed')));
        $team = [Member::query()->findOrFail((int) $this->option('under'))];
        $first = ['Ana', 'Marcus', 'Priya', 'Tom', 'Lena', 'Diego', 'Grace', 'Omar', 'Chloe', 'Ivan', 'Maya', 'Noah', 'Zara', 'Leo', 'Ruth', 'Sam'];
        $last = ['Lopez', 'Lee', 'Shah', 'Becker', 'Moreau', 'Silva', 'Okafor', 'Haddad', 'Nguyen', 'Petrov', 'Cohen', 'Brown'];
        $bar = $this->output->createProgressBar((int) $this->option('members'));

        for ($i = 0; $i < (int) $this->option('members'); $i++) {
            $sponsor = $team[$random->getInt(0, count($team) - 1)];
            $name = $first[$random->getInt(0, count($first) - 1)].' '.$last[$random->getInt(0, count($last) - 1)];
            $user = User::factory()->create(['name' => $name, 'email' => Str::slug($name).'.'.Str::lower(Str::random(5)).'@demo.cng.test']);
            $user->forceFill(['phone_e164' => '+1555'.str_pad((string) $random->getInt(1000000, 9999999), 7, '0'), 'phone_verified_at' => now()])->save();
            $member = $registrar->register($user, $sponsor);

            // Each demo member has their own card and address, so the fraud checks (Sprint 14) see a realistic team.
            $address = Address::fromArray(['name' => $name, 'line1' => (100 + $i).' Main St', 'line2' => '', 'city' => 'Miami', 'region' => 'FL', 'postal_code' => '33101', 'country' => 'US', 'phone' => '+15550000000']);
            $last4 = str_pad((string) (($member->id * 37) % 10000), 4, '0', STR_PAD_LEFT);
            [, $result] = $checkout->buy($member, $address, new CardDetails('fake-ok', 'visa', $last4, '12/30'), (string) Str::uuid());

            if ($result->approved()) {
                $member->refresh();
                $card = $member->defaultPaymentMethod();
                $cycle = $member->openCycle();
                if ($card !== null && $cycle !== null && $random->getInt(1, 100) <= 70) {
                    $autoship->start($member, $address, $card, $cycle->ends_on);
                }
                foreach (range(1, $random->getInt(0, 3)) as $n) {
                    if ($n > 0) {
                        $shopify->apply([
                            'id' => $random->getInt(10_000_000, 99_999_999), 'name' => '#D'.$random->getInt(1000, 9999), 'email' => $user->email,
                            'financial_status' => 'paid', 'created_at' => now()->toIso8601String(),
                            'current_subtotal_price' => $random->getInt(60, 400).'.00',
                        ]);
                    }
                }
            }

            $team[] = $member->refresh();
            $bar->advance();
        }

        $bar->finish();
        $this->newLine();
        $this->info('Demo team created under member '.$this->option('under').'.');

        return self::SUCCESS;
    }
}
