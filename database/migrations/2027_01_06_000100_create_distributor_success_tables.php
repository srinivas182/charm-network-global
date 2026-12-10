<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 10: link visits, in-app alerts and each person's alert choices. */
return new class extends Migration
{
    public function up(): void
    {
        // One row per member per day: how many people opened their personal link.
        Schema::create('link_visits', function (Blueprint $table) {
            $table->unsignedBigInteger('member_id');
            $table->date('day');
            $table->unsignedInteger('visits')->default(0);
            $table->primary(['member_id', 'day']);
            $table->foreign('member_id')->references('id')->on('members')->cascadeOnDelete();
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['notifiable_type', 'notifiable_id', 'read_at']);
        });

        Schema::create('alert_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 40);
            $table->boolean('email');
            $table->boolean('sms');
            $table->boolean('push');
            $table->timestamps();
            $table->unique(['user_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alert_preferences');
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('link_visits');
    }
};
