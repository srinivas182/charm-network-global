<?php

use App\Domain\Admin\Capability;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Sprint 16: member websites (builder drafts, the live version, staff review) and questions from visitors. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_sites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('status', 20)->default('draft');      // draft, in_review, published, changes_requested, unpublished
            $table->json('draft');                                // template, theme, language, sections
            $table->string('draft_photo', 120)->nullable();
            $table->json('live')->nullable();                     // what visitors see
            $table->string('live_photo', 120)->nullable();
            $table->json('flags')->nullable();                    // claim checker results for the draft
            $table->boolean('approved_once')->default(false);
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note', 500)->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->index('status');
        });

        Schema::create('site_leads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('email', 190)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('message', 1000);
            $table->boolean('consent_email')->default(false);
            $table->boolean('consent_sms')->default(false);
            $table->string('status', 12)->default('new');        // new, contacted, closed
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->nullable();

            $table->index(['member_id', 'status', 'created_at']);
        });

        foreach (['compliance', 'support'] as $slug) {
            $row = DB::table('staff_roles')->where('slug', $slug)->first(['id', 'capabilities']);
            if ($row !== null) {
                $caps = json_decode((string) $row->capabilities, true) ?: [];
                if (! in_array(Capability::ReviewSites->value, $caps, true)) {
                    $caps[] = Capability::ReviewSites->value;
                    DB::table('staff_roles')->where('id', $row->id)->update(['capabilities' => json_encode(array_values($caps))]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('site_leads');
        Schema::dropIfExists('member_sites');
    }
};
