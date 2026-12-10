<?php

use App\Domain\Admin\Capability;
use App\Domain\Compliance\TaxForm;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A keyed fingerprint of the tax number, so two members using the same SSN/EIN can be found
        // without decrypting every form. The number itself stays encrypted.
        Schema::table('tax_forms', function (Blueprint $table) {
            $table->char('tin_hash', 64)->nullable()->after('tin_last4')->index();
        });

        foreach (DB::table('tax_forms')->whereNotNull('tin')->get(['id', 'tin']) as $form) {
            try {
                $hash = TaxForm::fingerprint(Crypt::decryptString((string) $form->tin));
                if ($hash !== null) {
                    DB::table('tax_forms')->where('id', $form->id)->update(['tin_hash' => $hash]);
                }
            } catch (Throwable) {
                // unreadable value: left without a fingerprint
            }
        }

        // One case per suspicious pattern (e.g. "these three members share a card"), with evidence.
        Schema::create('risk_cases', function (Blueprint $table) {
            $table->id();
            $table->string('rule', 30);
            $table->char('fingerprint', 64);              // what links the members (hashed)
            $table->string('severity', 8);                // high, medium
            $table->string('status', 12)->default('open'); // open, cleared, confirmed
            $table->boolean('hold')->default(false);      // payouts held while open or confirmed
            $table->string('summary', 300);
            $table->json('evidence');
            $table->unsignedBigInteger('amount_cents')->default(0); // commissions earned by the members involved
            $table->timestamp('first_seen_at');
            $table->timestamp('last_seen_at');
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->timestamps();

            $table->unique(['rule', 'fingerprint']);
            $table->index(['status', 'severity']);
        });

        Schema::create('risk_case_members', function (Blueprint $table) {
            $table->foreignId('risk_case_id')->constrained()->cascadeOnDelete();
            $table->foreignId('member_id')->constrained()->cascadeOnDelete();
            $table->primary(['risk_case_id', 'member_id']);
            $table->index('member_id');
        });

        foreach (['compliance', 'finance'] as $slug) {
            $row = DB::table('staff_roles')->where('slug', $slug)->first(['id', 'capabilities']);
            if ($row !== null) {
                $caps = json_decode((string) $row->capabilities, true) ?: [];
                if (! in_array(Capability::ReviewRisk->value, $caps, true)) {
                    $caps[] = Capability::ReviewRisk->value;
                    DB::table('staff_roles')->where('id', $row->id)->update(['capabilities' => json_encode(array_values($caps))]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('risk_case_members');
        Schema::dropIfExists('risk_cases');
        Schema::table('tax_forms', fn (Blueprint $table) => $table->dropColumn('tin_hash'));
    }
};
