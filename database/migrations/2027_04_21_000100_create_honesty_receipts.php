<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 25c · Honesty Receipt: the retail sales log records the customer's email, the product
 * (Book or Clothing), quantity and the member's certification; the customer confirms the sale
 * from an emailed receipt. Monthly and urgent reminders are logged once each.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('retail_sales', function (Blueprint $table) {
            $table->string('customer_email', 190)->nullable()->after('customer_name');
            $table->string('product', 20)->nullable()->after('items');
            $table->unsignedSmallInteger('quantity')->nullable()->after('product');
            $table->timestamp('certified_at')->nullable();
            $table->string('certification_version', 20)->nullable();
            $table->string('certified_ip', 45)->nullable();
            $table->string('receipt_status', 20)->nullable()->index();
            $table->char('receipt_token_hash', 64)->nullable()->unique();
            $table->timestamp('receipt_sent_at')->nullable();
            $table->timestamp('receipt_answered_at')->nullable();
            $table->index('customer_email');
        });

        Schema::create('retail_receipt_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained()->cascadeOnDelete();
            $table->char('month', 7);
            $table->string('kind', 20);
            $table->timestamp('sent_at');
            $table->unique(['member_id', 'month', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('retail_receipt_reminders');
        Schema::table('retail_sales', function (Blueprint $table) {
            $table->dropIndex(['customer_email']);
            $table->dropUnique(['receipt_token_hash']);
            $table->dropIndex(['receipt_status']);
            $table->dropColumn(['customer_email', 'product', 'quantity', 'certified_at', 'certification_version', 'certified_ip', 'receipt_status', 'receipt_token_hash', 'receipt_sent_at', 'receipt_answered_at']);
        });
    }
};
