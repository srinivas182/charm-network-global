<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 24d · Pending email and phone changes (each proven twice), and the purchase attestation
 * recorded on every Books order.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contact_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10); // email | phone
            $table->string('value', 255);
            $table->string('token_hash', 64)->nullable()->unique();
            $table->timestamp('expires_at');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'kind']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->timestamp('attested_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_changes');
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('attested_at');
        });
    }
};
