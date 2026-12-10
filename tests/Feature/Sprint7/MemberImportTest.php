<?php

use App\Domain\Genealogy\GenealogyRepository;
use App\Domain\Members\Import\MemberImport;
use App\Domain\Members\Member;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    installPlatform();
    Notification::fake();
});

function importFile(array $lines): string
{
    $path = tempnam(sys_get_temp_dir(), 'cng-import-').'.csv';
    file_put_contents($path, implode("\n", $lines)."\n");

    return $path;
}

const IMPORT_HEADER = 'legacy_id,sponsor_legacy_id,name,email,mobile,username,joined_on,status';

it('checks a clean file without writing anything, then imports it sponsors-first in one go', function () {
    // The downline appears before its sponsor in the file on purpose.
    $file = importFile([
        IMPORT_HEADER,
        'A-3,A-2,Carol Third,carol@example.com,+1 555 010 0003,,2024-05-01,active',
        'A-1,,Alice First,Alice@Example.com,+15550100001,alice-first,2023-01-15,active',
        'A-2,A-1,Bob Second,bob@example.com,,,2023-06-01,cancelled',
    ]);

    $this->artisan('cng:import-members', ['file' => $file])->expectsOutputToContain('3 row(s) checked')->assertExitCode(0);
    expect(Member::query()->whereNotNull('legacy_ref')->count())->toBe(0);

    $map = storage_path('framework/testing-import-map.csv');
    $this->artisan('cng:import-members', ['file' => $file, '--commit' => true, '--invite' => true, '--map' => $map])->assertExitCode(0);

    $a1 = Member::query()->where('legacy_ref', 'A-1')->firstOrFail();
    $a2 = Member::query()->where('legacy_ref', 'A-2')->firstOrFail();
    $a3 = Member::query()->where('legacy_ref', 'A-3')->firstOrFail();

    expect($a1->sponsor_id)->toBe(3333)
        ->and($a2->sponsor_id)->toBe($a1->id)
        ->and($a3->sponsor_id)->toBe($a2->id)
        ->and($a1->username)->toBe('alice-first')
        ->and($a1->status)->toBe(Member::STATUS_PENDING)
        ->and($a1->legacy_status)->toBe('active')
        ->and($a1->joined_at->toDateString())->toBe('2023-01-15')
        ->and($a2->status)->toBe(Member::STATUS_CANCELLED)
        ->and($a1->user->email)->toBe('alice@example.com')
        ->and($a1->user->phone_e164)->toBe('+15550100001')
        ->and($a1->user->phone_verified_at)->toBeNull()
        ->and(app(GenealogyRepository::class)->uplines($a3->id, 5)->pluck('id')->all())->toContain($a2->id, $a1->id, 3333)
        ->and(file_get_contents($map))->toContain("A-1,{$a1->id}")
        ->and(DB::table('audit_logs')->where('action', 'members.imported')->exists())->toBeTrue();

    Notification::assertSentTo($a1->user, ResetPassword::class);
    Notification::assertNotSentTo($a2->user, ResetPassword::class);
    @unlink($map);
});

it('lists every problem with its line and imports nothing', function () {
    User::factory()->create(['email' => 'taken@example.com']);
    $file = importFile([
        IMPORT_HEADER,
        'B-1,,Ann,ann@example.com,555,,2023-01-01,active',          // mobile without country code
        'B-1,,Ann Again,ann2@example.com,,,,',                       // duplicate legacy id
        'B-3,NOPE,Cat,cat@example.com,,,,',                          // unknown sponsor
        'B-4,,Dan,taken@example.com,,,,',                             // email already on the platform
        'B-5,B-6,Eve,eve@example.com,,,,',                            // loop
        'B-6,B-5,Fay,fay@example.com,,,,',                            // loop
        'B-7,,Gus,gus@example.com,,Admin,2099-01-01,gold',           // reserved/invalid username, future date, bad status
    ]);

    $this->artisan('cng:import-members', ['file' => $file, '--commit' => true])->assertExitCode(1);

    $errors = app(MemberImport::class)->check($file)['errors'];
    $text = collect($errors)->map(fn ($e) => $e['line'].': '.$e['message'])->implode("\n");

    expect($text)->toContain('2: mobile "555" needs its country code')
        ->toContain('3: legacy_id B-1 appears twice')
        ->toContain('4: sponsor_legacy_id NOPE')
        ->toContain('5: email taken@example.com already has an account')
        ->toContain('6: legacy_id B-5 is part of a sponsor loop')
        ->toContain('7: legacy_id B-6 is part of a sponsor loop')
        ->toContain('8: joined_on "2099-01-01"')
        ->toContain('8: status "gold"')
        ->and(Member::query()->whereNotNull('legacy_ref')->count())->toBe(0);
});

it('refuses a file with missing columns, and links a second file to members already imported', function () {
    $this->artisan('cng:import-members', ['file' => importFile(['id,name', '1,X'])])->assertExitCode(1);

    $this->artisan('cng:import-members', ['file' => importFile([IMPORT_HEADER, 'C-1,,Cara,cara@example.com,,,,active']), '--commit' => true])->assertExitCode(0);
    $this->artisan('cng:import-members', ['file' => importFile([IMPORT_HEADER, 'C-2,C-1,Dora,dora@example.com,,,,active']), '--commit' => true])->assertExitCode(0);

    $c1 = Member::query()->where('legacy_ref', 'C-1')->firstOrFail();
    expect(Member::query()->where('legacy_ref', 'C-2')->value('sponsor_id'))->toBe($c1->id);

    $this->artisan('cng:import-members', ['file' => importFile([IMPORT_HEADER, 'C-1,,Cara,cara2@example.com,,,,'])])->assertExitCode(1);
});

it('finds an imported member on A2 by their old number', function () {
    $this->artisan('cng:import-members', ['file' => importFile([IMPORT_HEADER, 'OLD-77,,Hana,hana@example.com,,,,active']), '--commit' => true])->assertExitCode(0);

    $this->actingAs(owner())->get('/admin/members?q=OLD-77')->assertInertia(fn ($p) => $p->where('members.total', 1)->where('members.items.0.name', 'Hana'));
});
