<?php

use App\Domain\Admin\Capability;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Sprint 18: badges for healthy activity (never income) and the member's choice to appear on the company wall. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_badges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained()->cascadeOnDelete();
            $table->string('badge', 60);                 // e.g. first_books, autoship_6, academy:first-7-days
            $table->timestamp('earned_at');

            $table->unique(['member_id', 'badge']);
            $table->index('earned_at');
        });

        Schema::table('members', function (Blueprint $table) {
            $table->boolean('show_on_wall')->default(false)->after('annual_plan');
        });

        $row = DB::table('staff_roles')->where('slug', 'compliance')->first(['id', 'capabilities']);
        if ($row !== null) {
            $caps = json_decode((string) $row->capabilities, true) ?: [];
            if (! in_array(Capability::ManageRecognition->value, $caps, true)) {
                $caps[] = Capability::ManageRecognition->value;
                DB::table('staff_roles')->where('id', $row->id)->update(['capabilities' => json_encode(array_values($caps))]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('members', fn (Blueprint $table) => $table->dropColumn('show_on_wall'));
        Schema::dropIfExists('member_badges');
    }
};
