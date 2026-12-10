<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 7: members moved across from CNG's earlier system keep their old number and status for reference. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('members', function (Blueprint $table) {
            $table->string('legacy_ref', 40)->nullable()->unique();
            $table->string('legacy_status', 20)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('members', function (Blueprint $table) {
            $table->dropUnique(['legacy_ref']);
            $table->dropColumn(['legacy_ref', 'legacy_status']);
        });
    }
};
