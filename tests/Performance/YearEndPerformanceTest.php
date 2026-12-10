<?php

/*
| QA-24 scale proof for Sprint 4–5 work. Not part of the normal suite: composer perf.
| 100,000 members; PERF_PAYEES (default 20,000) of them with released commissions,
| an approved W-9, an ID check and a payout account. Targets:
|   payout draft for every payee < 30 s · 1099-NEC report for the year < 5 s
|   one member's data export < 1 s · filtered audit-log page over 200,000 entries < 300 ms
*/

use App\Domain\Payouts\PayoutService;
use App\Domain\Privacy\DataExporter;
use App\Domain\Tax\NecReport;
use App\Models\User;
use App\Support\Audit\AuditLog;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

function timed(callable $fn): array
{
    $start = hrtime(true);
    $result = $fn();

    return [$result, (hrtime(true) - $start) / 1e6];
}

it('drafts payouts, builds the 1099-NEC list, exports a member and filters the audit log at scale', function () {
    installPlatform();
    $members = (int) env('PERF_MEMBERS', 100000);
    $payees = (int) env('PERF_PAYEES', 20000);
    Artisan::call('cng:seed-network', ['--members' => $members]);

    $ids = DB::table('members')->where('id', '>', 3333)->orderBy('id')->limit($payees)->pluck('id');
    $now = now();
    $year = (int) $now->format('Y');

    foreach ($ids->chunk(2000) as $chunk) {
        DB::table('commission_entries')->insert($chunk->map(fn ($id) => [
            'member_id' => $id, 'kind' => 'books', 'source_ref' => 'PERF', 'rule_code' => 'books.level', 'rule_detail' => 'perf',
            'gross_cents' => 250000, 'net_cents' => 250000, 'plan_version' => 'v30', 'earned_at' => $now->copy()->subDays(20),
            'release_at' => $now->copy()->subDays(7), 'created_at' => $now->copy()->subDays(20),
        ])->all());
        DB::table('commission_entries')->insert($chunk->map(fn ($id) => [
            'member_id' => $id, 'kind' => 'payout', 'source_ref' => 'PAYOUT-0', 'rule_code' => 'payout', 'rule_detail' => 'perf',
            'gross_cents' => -210000, 'net_cents' => -210000, 'plan_version' => 'v30', 'earned_at' => $now, 'release_at' => $now, 'created_at' => $now->copy()->subDays(1),
        ])->all());
        DB::table('tax_forms')->insert($chunk->map(fn ($id) => [
            'member_id' => $id, 'form' => 'w9', 'status' => 'approved', 'legal_name' => 'Perf '.$id, 'tin_type' => 'ssn', 'tin' => encrypt('123456789', false),
            'tin_last4' => '6789', 'country' => 'US', 'address' => '{}', 'signed_name' => 'x', 'signed_at' => $now, 'created_at' => $now, 'updated_at' => $now,
        ])->all());
        DB::table('kyc_checks')->insert($chunk->map(fn ($id) => [
            'member_id' => $id, 'status' => 'approved', 'document_type' => 'passport', 'front_path' => 'x', 'created_at' => $now, 'updated_at' => $now,
        ])->all());
        DB::table('payout_accounts')->insert($chunk->map(fn ($id) => [
            'member_id' => $id, 'provider' => 'paymenture', 'account_ref' => "m{$id}@example.com", 'confirmed_at' => $now, 'created_at' => $now, 'updated_at' => $now,
        ])->all());
    }

    for ($i = 0; $i < 200; $i++) {
        DB::table('audit_logs')->insert(array_map(fn ($n) => [
            'actor_type' => 'user', 'actor_id' => 1, 'action' => $n % 50 === 0 ? 'override.granted' : 'security.signed_in',
            'target_type' => 'member', 'target_id' => (string) $n, 'created_at' => $now,
        ], range(1, 1000)));
    }

    [$draft, $draftMs] = timed(fn () => app(PayoutService::class)->draft());
    [$rows, $necMs] = timed(fn () => app(NecReport::class)->rows($year));
    $user = User::query()->whereHas('member', fn ($q) => $q->where('id', $ids->first()))->firstOrFail();
    [, $exportMs] = timed(fn () => app(DataExporter::class)->export($user));
    [$page, $auditMs] = timed(fn () => AuditLog::query()->where('action', 'like', 'override.%')->latest('id')->paginate(50));

    fwrite(STDERR, sprintf("\n%d members, %d payees · payout draft %.0f ms · 1099-NEC list %.0f ms · data export %.0f ms · audit page %.0f ms\n",
        $members, $payees, $draftMs, $necMs, $exportMs, $auditMs));

    expect($draft['batch']->count)->toBe($payees)
        ->and(count($rows))->toBe($payees)
        ->and($page->total())->toBe(4000)
        ->and($draftMs)->toBeLessThan(30000)
        ->and($necMs)->toBeLessThan(5000)
        ->and($exportMs)->toBeLessThan(1000)
        ->and($auditMs)->toBeLessThan(300);
})->group('performance');
