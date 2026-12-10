<?php

declare(strict_types=1);

use App\Domain\Markets\CountryCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 22: countries (markets) CNG has opened, exchange rates for showing local amounts,
 * the waiting list for closed countries, and each member's country.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('markets', function (Blueprint $table): void {
            $table->char('country', 2)->primary();
            $table->string('status', 10)->default('closed');
            $table->unsignedInteger('shipping_cents')->nullable();
            $table->string('tax_mode', 16)->default('duties_notice');
            $table->json('payout_providers');
            $table->json('checklist');
            $table->json('terms')->nullable();
            $table->string('terms_version', 20)->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('opened_at')->nullable();
            $table->timestamps();
        });

        Schema::create('exchange_rates', function (Blueprint $table): void {
            $table->char('currency', 3)->primary();
            $table->unsignedBigInteger('micro_per_usd'); // units of the currency per 1 USD × 1,000,000
            $table->timestamp('fetched_at');
        });

        Schema::create('market_waitlist', function (Blueprint $table): void {
            $table->id();
            $table->char('country', 2)->index();
            $table->string('name', 120);
            $table->string('email', 191);
            $table->string('locale', 5)->default('en');
            $table->foreignId('sponsor_id')->nullable()->constrained('members')->nullOnDelete();
            $table->timestamp('created_at');
            $table->unique(['country', 'email']);
        });

        Schema::table('members', function (Blueprint $table): void {
            $table->char('country', 2)->nullable()->index()->after('status');
        });
        Schema::table('enrollment_drafts', function (Blueprint $table): void {
            $table->char('country', 2)->nullable()->after('username');
            $table->boolean('country_terms')->default(false)->after('country');
        });

        // Each existing member's country: their latest shipping address, else the US.
        foreach (DB::table('members')->pluck('id') as $id) {
            $shipTo = DB::table('orders')->where('member_id', $id)->whereNotNull('ship_to')->latest('id')->value('ship_to');
            $country = is_string($shipTo) ? strtoupper((string) (json_decode($shipTo, true)['country'] ?? 'US')) : 'US';
            DB::table('members')->where('id', $id)->update(['country' => strlen($country) === 2 ? $country : 'US']);
        }

        // The US is open. Countries where members already live stay open so nobody is cut off;
        // A25 asks staff to complete their checklist.
        $inUse = DB::table('members')->whereNotNull('country')->distinct()->pluck('country')->push('US')->unique();
        foreach ($inUse as $code) {
            $us = $code === 'US';
            DB::table('markets')->insert([
                'country' => $code,
                'status' => CountryCatalog::isSanctioned((string) $code) ? 'closed' : 'open',
                'tax_mode' => $us ? 'sales_tax' : 'duties_notice',
                'payout_providers' => json_encode(['paymenture', 'payquicker']),
                'checklist' => json_encode(['legal_review' => $us, 'shipping' => $us, 'tax' => $us, 'payouts' => $us, 'documents' => $us]),
                'notes' => $us ? null : 'Opened automatically at the Sprint 22 upgrade because members already live here. Complete the checklist.',
                'opened_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('enrollment_drafts', fn (Blueprint $t) => $t->dropColumn(['country', 'country_terms']));
        Schema::table('members', fn (Blueprint $t) => $t->dropColumn('country'));
        Schema::dropIfExists('market_waitlist');
        Schema::dropIfExists('exchange_rates');
        Schema::dropIfExists('markets');
    }
};
