<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 4: refunds and chargebacks (M10), payouts (M9), compliance (M12), overrides.
 *
 * Sensitive values (TIN, KYC images) are encrypted with the application key; KYC files
 * live on the private disk and are served only to compliance roles.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Which gateway saved a card / took a payment: refunds and renewals go back to the same one.
        Schema::table('payment_methods', function (Blueprint $table) {
            $table->string('gateway', 12)->default('nmi')->after('member_id');
        });
        Schema::table('orders', function (Blueprint $table) {
            $table->string('gateway', 12)->nullable()->after('payment_method_id');
            $table->string('provider_transaction_id', 64)->nullable()->after('gateway')->index();
            $table->timestamp('refunded_at')->nullable()->after('paid_at');
        });

        Schema::create('chargebacks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained();
            $table->foreignId('member_id')->nullable()->constrained();
            $table->string('gateway', 12);
            $table->string('provider_ref', 80)->nullable();
            $table->unsignedBigInteger('amount_cents');
            $table->unsignedBigInteger('fee_cents');
            $table->string('status', 16)->default('open');      // open, won, lost
            $table->string('reason', 500)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['gateway', 'provider_ref']);
        });

        Schema::create('payout_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 16);                     // paymenture, payquicker, test
            $table->string('account_ref', 120);                 // the member's account email or id at the provider
            $table->timestamp('confirmed_at');                  // SMS-confirmed
            $table->timestamp('replaced_at')->nullable();
            $table->timestamps();

            $table->index(['member_id', 'replaced_at']);
        });

        Schema::create('payout_batches', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 16);
            $table->string('status', 16)->default('draft');     // draft, approved, sent, completed, cancelled
            $table->unsignedInteger('count')->default(0);
            $table->unsignedBigInteger('total_cents')->default(0);
            $table->string('funding_reference', 120)->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
        });

        Schema::create('payouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payout_batch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('member_id')->constrained();
            $table->foreignId('payout_account_id')->constrained();
            $table->unsignedBigInteger('amount_cents');
            $table->string('status', 16)->default('pending');   // pending, sent, paid, failed
            $table->string('provider_ref', 120)->nullable();
            $table->string('failure', 500)->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamps();

            $table->unique(['payout_batch_id', 'member_id']);
            $table->index(['member_id', 'status']);
        });

        Schema::create('tax_forms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained()->cascadeOnDelete();
            $table->string('form', 8);                          // w9, w8ben
            $table->string('status', 12)->default('submitted'); // submitted, approved, rejected, replaced
            $table->string('legal_name');
            $table->string('business_name')->nullable();
            $table->string('tax_classification', 40)->nullable();
            $table->string('tin_type', 12);                     // ssn, ein, foreign, none
            $table->text('tin')->nullable();                    // encrypted
            $table->char('tin_last4', 4)->nullable();
            $table->char('country', 2);
            $table->json('address');
            $table->date('date_of_birth')->nullable();          // W-8BEN
            $table->string('signed_name');
            $table->timestamp('signed_at');
            $table->string('signed_ip', 45)->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note', 500)->nullable();
            $table->timestamps();

            $table->index(['member_id', 'status']);
        });

        Schema::create('kyc_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained()->cascadeOnDelete();
            $table->string('status', 12)->default('submitted');
            $table->string('document_type', 20);                // drivers_license, passport, id_card
            $table->string('front_path');
            $table->string('back_path')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note', 500)->nullable();
            $table->timestamps();

            $table->index(['member_id', 'status']);
        });

        Schema::create('retail_sales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained()->cascadeOnDelete();
            $table->date('sold_on');
            $table->string('customer_name', 120);
            $table->string('items', 255);
            $table->unsignedBigInteger('amount_cents');
            $table->string('payment_method', 30);
            $table->string('confirmation', 120)->nullable();
            $table->timestamps();

            $table->index(['member_id', 'sold_on']);
        });

        Schema::create('compliance_attestations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained()->cascadeOnDelete();
            $table->char('month', 7);                           // 2026-12
            $table->string('statement', 500);
            $table->timestamp('attested_at');
            $table->string('ip', 45)->nullable();

            $table->unique(['member_id', 'month']);
        });

        Schema::create('member_overrides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);                         // extend_restart, keep_position, waive_instalment
            $table->json('details');
            $table->string('reason', 500);
            $table->timestamp('expires_at')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['member_id', 'type']);
        });
    }

    public function down(): void
    {
        foreach (['member_overrides', 'compliance_attestations', 'retail_sales', 'kyc_checks', 'tax_forms', 'payouts', 'payout_batches', 'payout_accounts', 'chargebacks'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn(['gateway', 'provider_transaction_id', 'refunded_at']));
        Schema::table('payment_methods', fn (Blueprint $table) => $table->dropColumn('gateway'));
    }
};
