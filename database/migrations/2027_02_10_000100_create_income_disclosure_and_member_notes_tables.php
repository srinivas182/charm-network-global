<?php

use App\Domain\Admin\Capability;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 15: Income Disclosure Statements (built from the ledger, frozen when published)
 * and staff notes for Member 360.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('income_disclosures', function (Blueprint $table) {
            $table->id();
            $table->string('label', 40);                         // e.g. "2027"
            $table->date('period_start');                         // business dates, America/New_York
            $table->date('period_end');                           // inclusive
            $table->string('status', 12)->default('draft');      // draft, published, superseded
            $table->string('version', 30)->nullable()->unique(); // IDS-2027-v1, set when published
            $table->json('figures');                              // the groups and totals; frozen once published
            $table->text('statement_text');                       // explanatory text approved by counsel
            $table->boolean('include_purchases')->default(true);
            $table->foreignId('built_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('built_at');
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'published_at']);
        });

        Schema::create('member_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained()->cascadeOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('body', 2000);
            $table->boolean('pinned')->default(false);
            $table->timestamp('created_at')->useCurrent();

            $table->index(['member_id', 'created_at']);
        });

        $row = DB::table('staff_roles')->where('slug', 'compliance')->first(['id', 'capabilities']);
        if ($row !== null) {
            $caps = json_decode((string) $row->capabilities, true) ?: [];
            if (! in_array(Capability::ManageDisclosure->value, $caps, true)) {
                $caps[] = Capability::ManageDisclosure->value;
                DB::table('staff_roles')->where('id', $row->id)->update(['capabilities' => json_encode(array_values($caps))]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('member_notes');
        Schema::dropIfExists('income_disclosures');
    }
};
