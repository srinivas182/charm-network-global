<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 25h · Each member is also a customer in the Shopify store, tagged "CNG Member". */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('members', function (Blueprint $table) {
            $table->string('shopify_customer_id', 60)->nullable();
            $table->string('shopify_email', 190)->nullable();   // the email last sent to Shopify
            $table->boolean('shopify_tagged')->default(false);
            $table->timestamp('shopify_synced_at')->nullable();
            $table->string('shopify_sync_error', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('members', function (Blueprint $table) {
            $table->dropColumn(['shopify_customer_id', 'shopify_email', 'shopify_tagged', 'shopify_synced_at', 'shopify_sync_error']);
        });
    }
};
