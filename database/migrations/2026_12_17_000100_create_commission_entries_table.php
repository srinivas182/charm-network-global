<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The commission ledger (M8): append-only. Every credit, skipped level, reversal and
 * wallet deduction is a new row; nothing is ever updated or deleted (rule 3). Each row
 * stores the rule that decided it and the plan version in force.
 *
 * Balances are always sums over this table: in hold = credits not yet released;
 * available = released credits minus deductions.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commission_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained('members');          // whose wallet
            $table->string('kind', 16);                                     // books, clothing, skipped, reversal, fee
            $table->string('source_type', 20)->nullable();                  // books_order, shopify_order, fee_schedule
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('source_ref', 40)->nullable();                   // CNG-…, #1042
            $table->foreignId('buyer_member_id')->nullable()->constrained('members');
            $table->unsignedSmallInteger('level')->nullable();              // 1-5 paid level; null for fees
            $table->unsignedSmallInteger('depth')->nullable();              // tree distance to the buyer
            $table->string('bucket', 4)->nullable();                        // L1, L2_5
            $table->string('rule_code', 40);
            $table->string('rule_detail', 500);
            $table->bigInteger('gross_cents')->default(0);                  // before deflation
            $table->bigInteger('net_cents')->default(0);                    // what moves the wallet (signed)
            $table->foreignId('member_cycle_id')->nullable()->constrained('member_cycles');   // beneficiary's cycle (deflation)
            $table->foreignId('buyer_cycle_id')->nullable()->constrained('member_cycles');    // buyer's cycle (clothing rank)
            $table->string('plan_version', 20);
            $table->timestamp('earned_at');
            $table->timestamp('release_at')->index();
            $table->foreignId('reverses_id')->nullable()->unique()->constrained('commission_entries');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['member_id', 'release_at']);
            $table->index(['member_id', 'kind', 'earned_at']);
            $table->index(['source_type', 'source_id']);
            $table->index(['member_cycle_id', 'bucket']);
            $table->index(['buyer_cycle_id', 'member_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commission_entries');
    }
};
