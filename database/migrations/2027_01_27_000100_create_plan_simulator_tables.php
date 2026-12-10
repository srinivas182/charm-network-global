<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What the engine knew when it decided each line (ranks, spends, auto-ship, why skipped), so a
        // proposed plan can be replayed exactly against real history. Written once, like the rest of the line.
        Schema::table('commission_entries', function (Blueprint $table) {
            $table->json('facts')->nullable()->after('rule_detail');
        });

        // A10 · plan drafts: a full set of plan settings that is never live until published.
        Schema::create('plan_drafts', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('base_version', 20);
            $table->json('settings');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('published_version', 20)->nullable();
            $table->timestamps();
        });

        // One "what-if" run of a draft over a period of real orders.
        Schema::create('plan_simulations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_draft_id')->constrained()->cascadeOnDelete();
            $table->date('period_from');
            $table->date('period_to');
            $table->string('status', 12)->default('queued'); // queued, running, done, failed
            $table->unsignedTinyInteger('progress')->default(0);
            $table->json('summary')->nullable();
            $table->text('error')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        // Per-member result (current vs proposed net) for sorting winners and losers.
        Schema::create('plan_simulation_members', function (Blueprint $table) {
            $table->foreignId('plan_simulation_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('member_id');
            $table->bigInteger('current_cents');
            $table->bigInteger('proposed_cents');
            $table->bigInteger('change_cents');
            $table->unsignedInteger('lines');

            $table->primary(['plan_simulation_id', 'member_id']);
            $table->index(['plan_simulation_id', 'change_cents']);
        });

        // Line-by-line before/after, for the member drill-down and the CSV.
        Schema::create('plan_simulation_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_simulation_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('member_id');
            $table->string('source_type', 20);
            $table->unsignedBigInteger('source_id');
            $table->string('source_ref', 40)->nullable();
            $table->string('kind', 16);
            $table->unsignedTinyInteger('level')->nullable();
            $table->timestamp('earned_at');
            $table->bigInteger('current_cents');
            $table->bigInteger('proposed_cents');
            $table->string('current_detail', 300)->nullable();
            $table->string('proposed_detail', 300)->nullable();
            $table->boolean('estimated')->default(false);

            $table->index(['plan_simulation_id', 'member_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_simulation_lines');
        Schema::dropIfExists('plan_simulation_members');
        Schema::dropIfExists('plan_simulations');
        Schema::dropIfExists('plan_drafts');
        Schema::table('commission_entries', fn (Blueprint $table) => $table->dropColumn('facts'));
    }
};
