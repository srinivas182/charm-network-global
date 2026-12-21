<?php

use App\Domain\Help\HelpStarter;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 24c · Records which auto-ship terms each member agreed to, and adds the new help article. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->timestamp('terms_accepted_at')->nullable();
            $table->string('terms_version', 20)->nullable();
            $table->timestamp('confirmed_at')->nullable();
        });

        if (Schema::hasTable('help_articles')) {
            app(HelpStarter::class)->install(); // adds only articles that are not there yet
        }
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropColumn(['terms_accepted_at', 'terms_version', 'confirmed_at']);
        });
    }
};
