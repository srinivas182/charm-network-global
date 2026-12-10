<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 6: the payee's own identifier at the payout provider (PayQuicker "user-…" token). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payout_accounts', function (Blueprint $table) {
            $table->string('provider_token', 64)->nullable()->after('account_ref');
            $table->string('provider_error', 255)->nullable()->after('provider_token');
        });
    }

    public function down(): void
    {
        Schema::table('payout_accounts', fn (Blueprint $table) => $table->dropColumn(['provider_token', 'provider_error']));
    }
};
