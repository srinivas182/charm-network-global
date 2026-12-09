<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Status and cycle engine (M5) and Shopify clothing orders (M7).
 *
 * Each member has one 30-day cycle at a time, anchored to their own start date.
 * Clothing purchases add volume to the open cycle and move the CP rank up
 * without resetting it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('members', function (Blueprint $table) {
            $table->timestamp('cycle_anchor_at')->nullable()->after('activated_at');
            $table->timestamp('dormant_at')->nullable()->after('cycle_anchor_at');
            $table->date('restart_deadline')->nullable()->after('dormant_at');
            $table->timestamp('forfeited_at')->nullable()->after('restart_deadline');
        });

        Schema::create('member_cycles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->date('starts_on');
            $table->date('ends_on');                                  // exclusive: the next cycle starts on this date
            $table->foreignId('books_order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->unsignedBigInteger('clothing_cents')->default(0); // own clothing purchases, after refunds
            $table->unsignedTinyInteger('cp_rank')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->unique(['member_id', 'number']);
            $table->index(['closed_at', 'ends_on']);
        });

        Schema::create('shopify_orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('shopify_order_id')->unique();
            $table->string('name', 30);                                 // #1042
            $table->string('email')->nullable();
            $table->foreignId('buyer_member_id')->nullable()->constrained('members')->nullOnDelete();
            $table->foreignId('credited_member_id')->nullable()->constrained('members')->nullOnDelete();
            $table->string('attribution', 20)->default('none');        // cart_ref, customer_ref, member_email, assigned, none
            $table->unsignedBigInteger('volume_cents');                 // clothing after discounts, excl. tax and shipping
            $table->unsignedBigInteger('refunded_cents')->default(0);
            $table->string('status', 16)->default('paid');              // paid, cancelled
            $table->string('ref', 40)->nullable();
            $table->foreignId('cycle_id')->nullable()->constrained('member_cycles')->nullOnDelete();
            $table->timestamp('ordered_at')->index();
            $table->timestamps();

            $table->index('credited_member_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shopify_orders');
        Schema::dropIfExists('member_cycles');

        Schema::table('members', function (Blueprint $table) {
            $table->dropColumn(['cycle_anchor_at', 'dormant_at', 'restart_deadline', 'forfeited_at']);
        });
    }
};
