<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 29g · Package tracking for clothing orders. Each Shopify fulfillment is one package
 * (Tapstitch and Trendsi ship separately, so one order can have several).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shopify_orders', function (Blueprint $table) {
            $table->string('financial_status', 24)->nullable()->after('status');
            $table->string('fulfillment_status', 16)->nullable()->after('financial_status'); // null/unfulfilled, partial, fulfilled, restocked
            $table->unsignedBigInteger('excluded_cents')->default(0)->after('volume_cents');   // protection and other non-clothing lines
            $table->json('vendors')->nullable()->after('excluded_cents');
        });

        Schema::create('shopify_shipments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shopify_order_id')->constrained('shopify_orders')->cascadeOnDelete();
            $table->unsignedBigInteger('shopify_fulfillment_id')->unique();
            $table->string('status', 20);                       // success, pending, open, cancelled, error, failure
            $table->string('shipment_status', 30)->nullable();  // label_printed, confirmed, in_transit, out_for_delivery, attempted_delivery, delivered, failure
            $table->string('carrier', 80)->nullable();
            $table->string('tracking_number', 80)->nullable();
            $table->string('tracking_url', 500)->nullable();
            $table->string('service', 80)->nullable();          // the fulfillment app (tapstitch, trendsi) or manual
            $table->string('vendor', 120)->nullable();
            $table->unsignedSmallInteger('item_count')->default(0);
            $table->timestamp('shipped_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('status_updated_at')->nullable();
            $table->string('notified_state', 20)->nullable();   // last state the member was alerted about
            $table->timestamps();

            $table->index(['shopify_order_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shopify_shipments');

        Schema::table('shopify_orders', function (Blueprint $table) {
            $table->dropColumn(['financial_status', 'fulfillment_status', 'excluded_cents', 'vendors']);
        });
    }
};
