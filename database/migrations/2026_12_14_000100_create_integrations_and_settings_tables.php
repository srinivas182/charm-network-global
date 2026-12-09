<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Provider keys entered by CNG in the back office (A15), and platform settings.
 *
 * integration_accounts holds one row per provider and mode (sandbox / live). The
 * values (keys, secrets, ids) are encrypted with the application key; saved secrets
 * are never sent back to the browser. integration_states records which mode is in use.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integration_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 20);        // nmi, avalara, lulu, shopify, twilio
            $table->string('mode', 10);            // sandbox, live
            $table->text('values')->nullable();    // encrypted JSON
            $table->timestamp('tested_at')->nullable();
            $table->boolean('test_passed')->nullable();
            $table->string('test_message', 500)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['provider', 'mode']);
        });

        Schema::create('integration_states', function (Blueprint $table) {
            $table->string('provider', 20)->primary();
            $table->string('active_mode', 10)->default('sandbox');
            $table->timestamp('live_since')->nullable();
            $table->timestamps();
        });

        Schema::create('platform_settings', function (Blueprint $table) {
            $table->string('key', 60)->primary();
            $table->json('value');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_settings');
        Schema::dropIfExists('integration_states');
        Schema::dropIfExists('integration_accounts');
    }
};
