<?php

use App\Domain\Admin\Capability;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Sprint 19: leader broadcasts, company announcements, and events with RSVPs and attendance. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('broadcasts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sender_member_id')->nullable()->constrained('members')->cascadeOnDelete(); // null = from CNG
            $table->foreignId('sender_user_id')->nullable()->constrained('users')->nullOnDelete();      // staff who wrote it
            $table->string('scope', 12);                       // directs, team, all
            $table->string('segment', 12)->default('any');     // any, active, new
            $table->json('subject');                           // {"en": "...", "es": "..."}
            $table->json('body');
            $table->string('status', 16);                      // pending_review, scheduled, sent, rejected, removed
            $table->json('flags')->nullable();
            $table->timestamp('send_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->unsignedInteger('recipients')->default(0);
            $table->string('review_note', 500)->nullable();
            $table->timestamps();

            $table->index(['status', 'send_at']);
            $table->index(['sender_member_id', 'created_at']);
        });

        Schema::create('broadcast_recipients', function (Blueprint $table) {
            $table->foreignId('broadcast_id')->constrained()->cascadeOnDelete();
            $table->foreignId('member_id')->constrained()->cascadeOnDelete();
            $table->timestamp('read_at')->nullable();

            $table->primary(['broadcast_id', 'member_id']);
            $table->index(['member_id', 'read_at']);
        });

        Schema::create('broadcast_mutes', function (Blueprint $table) {
            $table->foreignId('member_id')->constrained()->cascadeOnDelete();
            $table->foreignId('muted_member_id')->constrained('members')->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->primary(['member_id', 'muted_member_id']);
        });

        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('host_member_id')->nullable()->constrained('members')->cascadeOnDelete(); // null = CNG event
            $table->foreignId('host_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 120);
            $table->text('description');
            $table->string('language', 2)->default('en');
            $table->string('kind', 10);                         // online, in_person
            $table->text('meeting_url')->nullable();            // encrypted; shown only to people who signed up
            $table->string('address', 255)->nullable();
            $table->timestamp('starts_at');
            $table->unsignedSmallInteger('minutes')->default(60);
            $table->unsignedInteger('capacity')->nullable();
            $table->string('status', 16);                       // pending_review, published, rejected, cancelled
            $table->json('flags')->nullable();
            $table->string('checkin_code', 6);
            $table->string('replay_url', 255)->nullable();
            $table->string('review_note', 500)->nullable();
            $table->timestamps();

            $table->index(['status', 'starts_at']);
        });

        Schema::create('event_rsvps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('member_id')->constrained()->cascadeOnDelete();
            $table->string('status', 10)->default('going');     // going, cancelled
            $table->timestamp('attended_at')->nullable();
            $table->timestamp('reminded_day_at')->nullable();
            $table->timestamp('reminded_hour_at')->nullable();
            $table->timestamps();

            $table->unique(['event_id', 'member_id']);
        });

        foreach (['compliance', 'support'] as $slug) {
            $row = DB::table('staff_roles')->where('slug', $slug)->first(['id', 'capabilities']);
            if ($row !== null) {
                $caps = json_decode((string) $row->capabilities, true) ?: [];
                if (! in_array(Capability::ManageComms->value, $caps, true)) {
                    $caps[] = Capability::ManageComms->value;
                    DB::table('staff_roles')->where('id', $row->id)->update(['capabilities' => json_encode(array_values($caps))]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('event_rsvps');
        Schema::dropIfExists('events');
        Schema::dropIfExists('broadcast_mutes');
        Schema::dropIfExists('broadcast_recipients');
        Schema::dropIfExists('broadcasts');
    }
};
