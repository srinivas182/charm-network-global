<?php

use App\Domain\CompPlan\RetailFocusUpdate;
use Illuminate\Database\Migrations\Migration;

/** Sprint 25b/25d · Publishes CNG's 23 Dec 2026 plan change as a new plan version (from now on). */
return new class extends Migration
{
    public function up(): void
    {
        RetailFocusUpdate::apply();
    }

    public function down(): void
    {
        // Plan versions are never deleted (rule 2): retire it on A10 instead.
    }
};
