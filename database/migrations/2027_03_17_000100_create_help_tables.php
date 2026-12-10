<?php

declare(strict_types=1);

use App\Domain\Admin\Capability;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Sprint 20: help center articles and the help assistant's conversations. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('help_articles', function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 80)->unique();
            $table->string('topic', 30)->index();
            $table->json('title');
            $table->json('body');
            $table->json('keywords');
            $table->string('screen', 60)->nullable();
            $table->boolean('published')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->unsignedInteger('views')->default(0);
            $table->unsignedInteger('helpful')->default(0);
            $table->unsignedInteger('unhelpful')->default(0);
            $table->timestamps();
        });

        Schema::create('help_conversations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('member_id')->constrained()->cascadeOnDelete();
            $table->string('locale', 5)->default('en');
            $table->foreignId('support_ticket_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('help_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('help_conversation_id')->constrained()->cascadeOnDelete();
            $table->string('role', 10);
            $table->text('body');
            $table->text('question')->nullable();
            $table->string('source', 12)->nullable()->index();
            $table->string('intent', 30)->nullable();
            $table->foreignId('help_article_id')->nullable()->constrained()->nullOnDelete();
            $table->json('link')->nullable();
            $table->string('status', 10)->default('ready');
            $table->boolean('helpful')->nullable();
            $table->timestamps();
        });

        foreach (['compliance', 'support'] as $slug) {
            $row = DB::table('staff_roles')->where('slug', $slug)->first(['id', 'capabilities']);
            if ($row !== null) {
                $caps = json_decode((string) $row->capabilities, true) ?: [];
                if (! in_array(Capability::ManageHelp->value, $caps, true)) {
                    $caps[] = Capability::ManageHelp->value;
                    DB::table('staff_roles')->where('id', $row->id)->update(['capabilities' => json_encode(array_values($caps))]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('help_messages');
        Schema::dropIfExists('help_conversations');
        Schema::dropIfExists('help_articles');
    }
};
