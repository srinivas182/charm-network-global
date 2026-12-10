<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Phone notifications: one row per device/browser that turned them on.
        Schema::create('push_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->morphs('subscribable', 'push_subscriptions_subscribable_morph_idx');
            $table->string('endpoint', 500)->unique();
            $table->string('public_key')->nullable();
            $table->string('auth_token')->nullable();
            $table->string('content_encoding')->nullable();
            $table->timestamps();
        });

        // Notes an upline sends a downline member through the platform (no phone numbers shared).
        Schema::create('team_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sender_member_id')->constrained('members')->cascadeOnDelete();
            $table->foreignId('recipient_member_id')->constrained('members')->cascadeOnDelete();
            $table->string('reason', 30);
            $table->string('text', 500);
            $table->timestamp('created_at')->useCurrent();

            $table->index(['sender_member_id', 'created_at']);
            $table->index(['recipient_member_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('team_notes');
        Schema::dropIfExists('push_subscriptions');
    }
};
