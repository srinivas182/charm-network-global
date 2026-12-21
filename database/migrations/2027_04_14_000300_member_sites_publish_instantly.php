<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 24a · Members publish instantly. Records publish attempts the checker blocked (for A19's
 * "Blocked at publish" list) and whether staff took a site offline (its next publish is reviewed).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('member_sites', function (Blueprint $table) {
            $table->timestamp('blocked_at')->nullable()->index();
            $table->json('blocked_flags')->nullable();
            $table->boolean('held_by_staff')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('member_sites', function (Blueprint $table) {
            $table->dropColumn(['blocked_at', 'blocked_flags', 'held_by_staff']);
        });
    }
};
