<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per order the commission engine has posted, so a repeated event (or a
 * re-synced Shopify order) never pays twice, even when it produced no entries.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commission_runs', function (Blueprint $table) {
            $table->id();
            $table->string('source_type', 20);
            $table->unsignedBigInteger('source_id');
            $table->string('outcome', 40);              // posted, restart_not_paid, retail_tbc, buyer_unqualified, reversed
            $table->unsignedInteger('entries')->default(0);
            $table->timestamp('posted_at');
            $table->timestamp('reversed_at')->nullable();

            $table->unique(['source_type', 'source_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commission_runs');
    }
};
