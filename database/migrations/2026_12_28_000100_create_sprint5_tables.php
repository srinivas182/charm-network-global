<?php

declare(strict_types=1);

use App\Domain\Admin\Capability;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 5: marketing consents (TCPA / email), privacy requests (CCPA / UK GDPR),
 * signed-in sessions, support tickets, and the tax.export capability.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Append-only: the current state per channel is the latest row.
        Schema::create('consents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('channel', 24);             // sms_marketing, email_marketing
            $table->boolean('granted');
            $table->text('wording')->nullable();        // exactly what the person agreed to
            $table->string('source', 24);              // settings, join, sms_reply, mailchimp, admin, privacy
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['user_id', 'channel', 'id']);
        });

        Schema::create('privacy_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('member_id')->nullable()->index();
            $table->string('reference', 20)->unique();
            $table->string('type', 12);                // export, delete
            $table->string('status', 16)->default('received')->index(); // received, completed, denied
            $table->string('jurisdiction', 12);        // ccpa, uk_gdpr
            $table->string('verified_by', 24);         // sms_code, staff
            $table->date('due_on');
            $table->date('extended_to')->nullable();
            $table->text('extension_reason')->nullable();
            $table->string('file_path')->nullable();   // encrypted export
            $table->timestamp('file_expires_at')->nullable();
            $table->text('response')->nullable();      // what the member is told
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('user_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->char('session_hash', 64)->unique();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('last_seen_at')->index();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['user_id', 'last_seen_at']);
        });

        Schema::create('support_tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('member_id')->nullable()->index();
            $table->string('category', 20);
            $table->string('subject', 150);
            $table->text('body');
            $table->string('order_reference', 40)->nullable();
            $table->string('status', 16)->default('received'); // received, new, open, pending, solved, closed
            $table->unsignedBigInteger('zendesk_id')->nullable()->index();
            $table->string('sync_error', 255)->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('anonymized_at')->nullable();
        });

        Schema::table('enrollment_drafts', function (Blueprint $table) {
            $table->boolean('marketing_sms')->default(false);
            $table->boolean('marketing_email')->default(false);
        });

        // New capability for existing installs: exporting full tax numbers for the 1099-NEC.
        foreach (['finance'] as $slug) {
            $row = DB::table('staff_roles')->where('slug', $slug)->first(['id', 'capabilities']);
            if ($row !== null) {
                $caps = json_decode((string) $row->capabilities, true) ?: [];
                if (! in_array(Capability::ExportTax->value, $caps, true)) {
                    $caps[] = Capability::ExportTax->value;
                    DB::table('staff_roles')->where('id', $row->id)->update(['capabilities' => json_encode(array_values($caps))]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::table('enrollment_drafts', fn (Blueprint $table) => $table->dropColumn(['marketing_sms', 'marketing_email']));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('anonymized_at'));
        Schema::dropIfExists('support_tickets');
        Schema::dropIfExists('user_sessions');
        Schema::dropIfExists('privacy_requests');
        Schema::dropIfExists('consents');
    }
};
