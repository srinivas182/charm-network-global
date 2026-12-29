<?php

declare(strict_types=1);

use App\Domain\Sites\SiteContent;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 29b · Approved website wording members choose from, and per-site records of text staff approved.
 * Websites already live keep their current wording (it was published under the earlier rules).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_messages', function (Blueprint $table) {
            $table->id();
            $table->string('slot', 40);
            $table->string('language', 2);
            $table->text('text');
            $table->boolean('active')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['slot', 'language', 'active']);
        });

        Schema::table('member_sites', function (Blueprint $table) {
            $table->json('approved_texts')->nullable();
            $table->json('custom_texts')->nullable();
        });

        $now = now();
        $sort = [];
        foreach (require database_path('data/site-messages-2026-12.php') as [$slot, $language, $text]) {
            $sort[$slot] = ($sort[$slot] ?? 0) + 1;
            DB::table('site_messages')->insert(['slot' => $slot, 'language' => $language, 'text' => $text, 'active' => true, 'sort' => $sort[$slot], 'created_at' => $now, 'updated_at' => $now]);
        }

        foreach (DB::table('member_sites')->whereNotNull('live')->get(['id', 'live']) as $site) {
            $live = json_decode((string) $site->live, true);
            if (is_array($live)) {
                DB::table('member_sites')->where('id', $site->id)->update(['approved_texts' => json_encode(SiteContent::texts($live))]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('member_sites', function (Blueprint $table) {
            $table->dropColumn(['approved_texts', 'custom_texts']);
        });
        Schema::dropIfExists('site_messages');
    }
};
