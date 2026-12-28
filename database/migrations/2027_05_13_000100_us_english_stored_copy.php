<?php

use App\Domain\Website\UsEnglishCopy;
use App\Support\Audit\AuditLogger;
use Illuminate\Database\Migrations\Migration;

/**
 * 28 Dec 2026 review: website pages, blog posts, Academy and help articles stored at install still
 * carried British spellings and missing Oxford commas. Rewrites CNG's own copy once (see UsEnglishCopy).
 * Wording only; there is nothing to reverse.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(UsEnglishCopy::class)->apply(app(AuditLogger::class));
    }

    public function down(): void {}
};
