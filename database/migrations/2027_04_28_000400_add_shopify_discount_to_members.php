<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 25d · Each member's personal 20% Shopify discount code (wholesale for them, discount for their customers). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('members', function (Blueprint $table) {
            $table->string('shopify_discount_code', 40)->nullable()->unique();
            $table->string('shopify_discount_id', 80)->nullable();
            $table->boolean('shopify_discount_active')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('members', function (Blueprint $table) {
            $table->dropUnique(['shopify_discount_code']);
            $table->dropColumn(['shopify_discount_code', 'shopify_discount_id', 'shopify_discount_active']);
        });
    }
};
