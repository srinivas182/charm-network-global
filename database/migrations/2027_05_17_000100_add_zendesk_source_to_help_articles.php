<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 29f · Help articles imported from the Zendesk Help Center, kept in step with Zendesk. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('help_articles', function (Blueprint $table) {
            $table->string('source', 16)->default('cng');                  // cng, zendesk
            $table->unsignedBigInteger('external_id')->nullable()->unique(); // Zendesk article id
            $table->string('external_url', 500)->nullable();
            $table->timestamp('external_updated_at')->nullable();           // Zendesk's updated_at at the last import
            $table->boolean('edited_locally')->default(false);              // staff changed it here: imports no longer overwrite it
            $table->boolean('changed_in_zendesk')->default(false);          // Zendesk changed it after a local edit
        });
    }

    public function down(): void
    {
        Schema::table('help_articles', function (Blueprint $table) {
            $table->dropUnique(['external_id']);
            $table->dropColumn(['source', 'external_id', 'external_url', 'external_updated_at', 'edited_locally', 'changed_in_zendesk']);
        });
    }
};
