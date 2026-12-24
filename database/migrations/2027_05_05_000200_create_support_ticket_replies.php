<?php

declare(strict_types=1);

use App\Domain\Admin\Capability;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tester round 24 Dec · A27 Support tickets: staff read and answer D14 tickets on the platform
 * (Zendesk stays optional). Replies form one conversation the member also sees on D14.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_ticket_replies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('support_ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->boolean('from_staff');
            $table->text('body');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['support_ticket_id', 'id']);
        });

        Schema::table('support_tickets', function (Blueprint $table): void {
            $table->timestamp('last_reply_at')->nullable();
            $table->boolean('waiting_on_staff')->default(true)->index();
        });

        $row = DB::table('staff_roles')->where('slug', 'support')->first(['id', 'capabilities']);
        if ($row !== null) {
            $caps = json_decode((string) $row->capabilities, true) ?: [];
            if (! in_array(Capability::AnswerSupport->value, $caps, true)) {
                $caps[] = Capability::AnswerSupport->value;
                DB::table('staff_roles')->where('id', $row->id)->update(['capabilities' => json_encode(array_values($caps))]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('support_tickets', function (Blueprint $table): void {
            $table->dropIndex(['waiting_on_staff']);
            $table->dropColumn(['last_reply_at', 'waiting_on_staff']);
        });
        Schema::dropIfExists('support_ticket_replies');
    }
};
