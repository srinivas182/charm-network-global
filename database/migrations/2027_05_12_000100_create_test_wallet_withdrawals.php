<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 28a · simulated withdrawals from the test Paymenture wallet (test mode only; no money moves). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('test_wallet_withdrawals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('member_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('amount_cents');
            $table->string('bank_last4', 4);
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('test_wallet_withdrawals');
    }
};
