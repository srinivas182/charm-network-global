<?php

use App\Domain\Compliance\Compliance;
use App\Domain\Compliance\KycCheck;
use App\Domain\Compliance\TaxForm;
use App\Domain\Privacy\DataRetention;
use App\Domain\Privacy\PrivacyRequest;
use App\Domain\Privacy\PrivacyRequests;
use App\Domain\Security\SessionTracker;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    installPlatform();
    Notification::fake();
    Storage::fake('local');
});

it('cleans housekeeping data past its period and never touches financial records', function () {
    $member = activeMember();
    $user = $member->user;
    $ledger = DB::table('commission_entries')->count();
    $audit = DB::table('audit_logs')->count();

    app(SessionTracker::class)->touch($user, Str::random(40), '10.0.0.1', 'UA');
    app(SessionTracker::class)->touch($user, Str::random(40), '10.0.0.2', 'UA');
    DB::table('user_sessions')->where('ip', '10.0.0.1')->update(['last_seen_at' => now()->subDays(91)]);
    DB::table('known_devices')->insert(['user_id' => $user->id, 'device_hash' => str_repeat('b', 64), 'last_seen_at' => now()->subDays(401), 'created_at' => now(), 'updated_at' => now()]);
    DB::table('enrollment_drafts')->insert(['id' => (string) Str::uuid(), 'resume_token_hash' => str_repeat('a', 64), 'sponsor_id' => 3333, 'name' => 'Gone', 'email' => 'gone@example.com',
        'password_hash' => 'x', 'expires_at' => now()->subDays(31), 'created_at' => now(), 'updated_at' => now()]);
    DB::table('failed_jobs')->insert(['uuid' => (string) Str::uuid(), 'connection' => 'redis', 'queue' => 'default', 'payload' => '{"email":"x@example.com"}', 'exception' => 'x', 'failed_at' => now()->subDays(31)]);
    $export = app(PrivacyRequests::class)->open($user, PrivacyRequest::EXPORT, 'sms_code');
    $this->travel(8)->days();

    $dry = app(DataRetention::class)->run(dryRun: true);
    expect($dry['sessions'])->toBe(1)->and(DB::table('user_sessions')->count())->toBe(2);

    $done = app(DataRetention::class)->run();

    expect($done)->toMatchArray(['privacy_exports' => 1, 'sessions' => 1, 'abandoned_joins' => 1, 'failed_jobs' => 1])
        ->and($done['devices'])->toBe(1)
        ->and(DB::table('user_sessions')->count())->toBe(1)
        ->and(Storage::disk('local')->exists((string) $export->file_path))->toBeFalse()
        ->and($export->fresh()->file_path)->toBeNull()
        ->and(DB::table('commission_entries')->count())->toBe($ledger)
        ->and(DB::table('audit_logs')->where('action', 'privacy.retention_applied')->exists())->toBeTrue()
        ->and(DB::table('audit_logs')->count())->toBe($audit + 3); // export requested + ready, then the retention run
});

it('keeps legal records until their period is set, then removes only the personal parts', function () {
    $member = activeMember();
    $kyc = app(Compliance::class)->submitKyc($member, 'passport', UploadedFile::fake()->image('p.jpg'), null);
    $kyc->forceFill(['status' => 'approved', 'reviewed_at' => now()->subDays(800)])->save();
    $old = TaxForm::create(['member_id' => $member->id, 'form' => 'w9', 'status' => TaxForm::REPLACED, 'legal_name' => 'X', 'tin_type' => 'ssn', 'tin' => '123456789', 'tin_last4' => '6789',
        'country' => 'US', 'address' => [], 'signed_name' => 'X', 'signed_at' => now()]);
    DB::table('tax_forms')->where('id', $old->id)->update(['updated_at' => now()->subDays(2000)]);

    $first = app(DataRetention::class)->run();
    expect($first)->not->toHaveKey('kyc_images')
        ->and(Storage::disk('local')->exists($kyc->front_path))->toBeTrue()
        ->and($old->fresh()->tin)->toBe('123456789');

    config(['cng-retention.kyc_images' => 730, 'cng-retention.replaced_tax_numbers' => 1460]);
    $second = app(DataRetention::class)->run();

    expect($second['kyc_images'])->toBe(1)->and($second['replaced_tax_numbers'])->toBe(1)
        ->and(Storage::disk('local')->exists($kyc->front_path))->toBeFalse()
        ->and(KycCheck::query()->find($kyc->id)->status)->toBe('approved')
        ->and($old->fresh()->tin)->toBeNull()
        ->and($old->fresh()->tin_last4)->toBe('6789');
});

it('shows the keeping periods on A13 and runs every night', function () {
    $this->artisan('cng:retention', ['--dry-run' => true])->expectsOutputToContain('kept (not set)')->assertExitCode(0);
    app(DataRetention::class)->run();

    $this->actingAs(staff('compliance'))->get('/admin/privacy')->assertInertia(fn (Assert $p) => $p
        ->where('retention.policy.1.label', 'Signed-in session records')
        ->where('retention.policy.1.days', 90)
        ->where('retention.policy.5.days', null)
        ->where('retention.lastRun.counts.sessions', 0));

    $events = collect(app(Schedule::class)->events())->map(fn ($e) => $e->command ?? '')->implode(' ');
    expect($events)->toContain('cng:retention');
});

it('lets a retention period for legal records be switched on later', function () {
    expect(true)->toBeTrue();
})->todo('Set kyc_images, replaced_tax_numbers, closed_ticket_text and retail_customer_names once CNG\'s counsel confirms the periods — TO BE CONFIRMED');
