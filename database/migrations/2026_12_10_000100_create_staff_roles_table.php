<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Staff roles for the Super Admin back office (A14). Each role is a set of
 * capabilities stored as a JSON list; the Owner role is a system role that
 * always has every capability and cannot be edited or removed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_roles', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 40)->unique();
            $table->string('name', 80);
            $table->json('capabilities');
            $table->boolean('is_system')->default(false);
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('phone_e164', 20)->nullable()->unique()->after('email');
            $table->timestamp('phone_verified_at')->nullable()->after('phone_e164');
            $table->text('two_factor_recovery_codes')->nullable()->after('password');
            $table->foreignId('staff_role_id')->nullable()->after('two_factor_recovery_codes')->constrained('staff_roles')->nullOnDelete();
            $table->timestamp('disabled_at')->nullable()->after('staff_role_id');
            $table->timestamp('last_login_at')->nullable()->after('disabled_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('staff_role_id');
            $table->dropUnique(['phone_e164']);
            $table->dropColumn(['phone_e164', 'phone_verified_at', 'two_factor_recovery_codes', 'disabled_at', 'last_login_at']);
        });

        Schema::dropIfExists('staff_roles');
    }
};
