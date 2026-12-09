<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Members and the genealogy closure table (ADR-0004).
 *
 * members.id IS the member ID shown to people (root 3333, then 3334, 3335 ...);
 * auto-increment never reuses an ID. genealogy_closure holds one row per
 * (ancestor, descendant) pair including the member itself at depth 0, so the
 * upline at any depth and the downline per level are single indexed queries.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('sponsor_id')->nullable()->index();
            $table->string('username', 30)->nullable()->unique();
            $table->string('status', 16)->default('pending')->index(); // pending, active, dormant, forfeited, cancelled
            $table->string('annual_plan', 16)->nullable();             // lump_sum, instalments
            $table->timestamp('joined_at');
            $table->timestamp('activated_at')->nullable();
            $table->timestamps();

            $table->foreign('sponsor_id')->references('id')->on('members')->restrictOnDelete();
        });

        Schema::create('genealogy_closure', function (Blueprint $table) {
            $table->unsignedBigInteger('ancestor_id');
            $table->unsignedBigInteger('descendant_id');
            $table->unsignedInteger('depth');

            $table->primary(['ancestor_id', 'descendant_id']);
            $table->index(['descendant_id', 'depth']);
            $table->index(['ancestor_id', 'depth']);
            $table->foreign('ancestor_id')->references('id')->on('members')->cascadeOnDelete();
            $table->foreign('descendant_id')->references('id')->on('members')->cascadeOnDelete();
        });

        Schema::create('agreement_acceptances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('document', 40);   // distributor_agreement, cancellation_right, income_disclosure, age_18, sms_consent
            $table->string('version', 20);
            $table->timestamp('accepted_at');
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();

            $table->index(['user_id', 'document']);
        });

        Schema::create('enrollment_drafts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->char('resume_token_hash', 64)->unique();
            $table->unsignedBigInteger('sponsor_id');
            $table->string('step', 16)->default('phone');            // phone, plan, done
            $table->string('name');
            $table->string('email');
            $table->string('password_hash');
            $table->string('username', 30)->nullable();
            $table->string('phone_e164', 20)->nullable();
            $table->timestamp('phone_verified_at')->nullable();
            $table->unsignedBigInteger('member_id')->nullable();
            $table->timestamp('expires_at');
            $table->timestamps();

            $table->index('email');
        });

        Schema::create('known_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->char('device_hash', 64);
            $table->char('trust_token_hash', 64)->nullable();
            $table->timestamp('trusted_until')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('last_seen_at');
            $table->timestamps();

            $table->unique(['user_id', 'device_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('known_devices');
        Schema::dropIfExists('enrollment_drafts');
        Schema::dropIfExists('agreement_acceptances');
        Schema::dropIfExists('genealogy_closure');
        Schema::dropIfExists('members');
    }
};
