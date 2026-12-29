<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 29c · Identity checks and tax forms now happen in Paymenture. The platform keeps only the
 * status: no ID images, no tax numbers.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('paymenture_compliance', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->unique()->constrained('members')->cascadeOnDelete();
            $table->string('kyc_status', 20)->default('not_started'); // not_started, pending, verified, rejected, cancelled, expired, blacklisted
            $table->timestamp('kyc_started_at')->nullable();
            $table->timestamp('kyc_checked_at')->nullable();
            $table->timestamp('kyc_verified_at')->nullable();
            $table->timestamp('w9_confirmed_at')->nullable();       // US member confirmed the W-9 is done in the e-wallet
            $table->string('w9_confirmed_name', 120)->nullable();
            $table->string('w9_confirmed_ip', 45)->nullable();
            $table->timestamps();

            $table->index(['kyc_status', 'kyc_checked_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('paymenture_compliance');
    }
};
