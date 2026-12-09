<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Books commerce (M6), annual fees (M11) and fulfilment.
 *
 * All money is integer cents (ADR-0002). Card numbers never reach these tables:
 * payment_methods stores only NMI's Customer Vault id and display details.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('sku', 40)->unique();
            $table->string('name');
            $table->string('lulu_pod_package_id', 60)->nullable();
            $table->string('interior_path')->nullable();
            $table->string('cover_path')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('payment_methods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained()->cascadeOnDelete();
            $table->string('vault_id', 64);
            $table->string('brand', 20)->nullable();
            $table->char('last4', 4)->nullable();
            $table->string('expiry', 7)->nullable(); // MM/YY
            $table->boolean('is_default')->default(true);
            $table->timestamps();

            $table->index(['member_id', 'is_default']);
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 24)->unique();          // CNG-B-000123: platform charges are distinct from Shopify
            $table->uuid('idempotency_key')->unique();
            $table->foreignId('member_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source', 16);                       // join, one_time, autoship, restart, fee
            $table->string('status', 16)->default('pending');   // pending, paid, failed, refunded, voided
            $table->unsignedInteger('books_quantity')->default(0);
            $table->unsignedBigInteger('subtotal_cents')->default(0);
            $table->unsignedBigInteger('shipping_cents')->default(0);
            $table->unsignedBigInteger('tax_cents')->default(0);
            $table->unsignedBigInteger('total_cents')->default(0);
            $table->string('currency', 3)->default('USD');
            $table->string('tax_status', 16)->default('none');  // none, quoted, committed, failed
            $table->string('tax_document_code', 64)->nullable();
            $table->json('ship_to')->nullable();
            $table->string('email')->nullable();
            $table->foreignId('payment_method_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('subscription_id')->nullable();
            $table->timestamp('paid_at')->nullable()->index();
            $table->timestamps();

            $table->index(['member_id', 'status']);
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);                     // books, shipping, join_fee, annual_fee, instalment
            $table->string('description');
            $table->unsignedInteger('quantity')->default(1);
            $table->unsignedBigInteger('amount_cents');     // line total
            $table->boolean('commissionable')->default(false);
            $table->timestamps();
        });

        Schema::create('payment_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('type', 10);                     // sale, void, refund
            $table->string('result', 10);                   // approved, declined, error
            $table->string('provider_transaction_id', 64)->nullable();
            $table->string('response_code', 10)->nullable();
            $table->string('message', 255)->nullable();
            $table->unsignedBigInteger('amount_cents');
            $table->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('status', 16)->default('active');    // active, past_due, paused, cancelled
            $table->date('next_charge_on')->index();
            $table->unsignedSmallInteger('failed_attempts')->default(0);
            $table->date('next_retry_on')->nullable();
            $table->date('skip_until')->nullable();
            $table->json('ship_to');
            $table->foreignId('payment_method_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
        });

        Schema::create('fulfilments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('status', 20)->default('queued');    // queued, created, in_production, shipped, rejected, cancelled, error
            $table->string('lulu_job_id', 40)->nullable()->index();
            $table->string('tracking_url')->nullable();
            $table->string('problem', 500)->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamps();
        });

        Schema::create('fee_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);                     // join_fee, instalment, lump_sum
            $table->unsignedSmallInteger('sequence')->default(0);
            $table->date('due_on')->index();
            $table->unsignedBigInteger('amount_cents');
            $table->string('status', 16)->default('due');   // due, paid, failed, waived
            $table->string('paid_via', 16)->nullable();     // card, commissions
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('failed_attempts')->default(0);
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        Schema::table('enrollment_drafts', function (Blueprint $table) {
            $table->string('annual_plan', 16)->nullable()->after('phone_verified_at');
            $table->boolean('sms_consent')->default(false)->after('annual_plan');
            $table->timestamp('agreements_accepted_at')->nullable()->after('sms_consent');
        });
    }

    public function down(): void
    {
        Schema::table('enrollment_drafts', function (Blueprint $table) {
            $table->dropColumn(['annual_plan', 'sms_consent', 'agreements_accepted_at']);
        });

        foreach (['fee_schedules', 'fulfilments', 'subscriptions', 'payment_transactions', 'order_items', 'orders', 'payment_methods', 'products'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
