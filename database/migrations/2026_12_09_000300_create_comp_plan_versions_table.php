<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Versioned compensation plan. Values are configuration, not code (ADR-0003).
 * A version becomes immutable once live; every commission entry will store the
 * version id that produced it, so plan changes are never retroactive.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('comp_plan_versions', function (Blueprint $table) {
            $table->id();
            $table->string('version', 32)->unique();          // e.g. "v30"
            $table->string('status', 16)->default('draft');  // draft, live, retired
            $table->timestamp('effective_at')->nullable();
            $table->json('settings');
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamp('activated_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'effective_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('comp_plan_versions');
    }
};
