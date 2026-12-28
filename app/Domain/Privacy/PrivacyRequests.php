<?php

declare(strict_types=1);

namespace App\Domain\Privacy;

use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Clock\PlatformClock;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * CCPA and UK GDPR requests. Deadlines: CCPA 45 days (one extension of 45 days); UK GDPR one
 * month (extendable by two months). A copy of the data is produced at once; a deletion is
 * reviewed by staff, who carry it out or deny it with a reason.
 */
final class PrivacyRequests
{
    public const DOWNLOAD_DAYS = 7;

    public function __construct(
        private readonly DataExporter $exporter,
        private readonly Anonymizer $anonymizer,
        private readonly AuditLogger $audit,
        private readonly PlatformClock $clock,
    ) {}

    /** Opens a request. The caller has verified the person (SMS code, or staff checks). */
    public function open(User $user, string $type, string $verifiedBy, ?User $actor = null): PrivacyRequest
    {
        if (! in_array($type, [PrivacyRequest::EXPORT, PrivacyRequest::DELETE], true)) {
            throw new InvalidArgumentException('Choose a copy of your data or deletion.');
        }

        if ($type === PrivacyRequest::DELETE && PrivacyRequest::query()->where(['user_id' => $user->id, 'type' => $type, 'status' => PrivacyRequest::RECEIVED])->exists()) {
            throw new InvalidArgumentException('A deletion request is already open. Our team will reply by its due date.');
        }

        $today = $this->clock->today();
        $jurisdiction = $this->jurisdiction($user);
        $request = PrivacyRequest::create([
            'user_id' => $user->id,
            'member_id' => $user->member?->id,
            'reference' => 'PR-'.strtoupper(Str::random(8)),
            'type' => $type,
            'status' => PrivacyRequest::RECEIVED,
            'jurisdiction' => $jurisdiction,
            'verified_by' => $verifiedBy,
            'due_on' => $jurisdiction === PrivacyRequest::UK_GDPR ? $today->addMonthNoOverflow() : $today->addDays(45),
        ]);
        $this->audit->record('privacy.requested', $user, null, ['reference' => $request->reference, 'type' => $type, 'verified_by' => $verifiedBy], $actor ?? $user);

        if ($type === PrivacyRequest::EXPORT) {
            $this->fulfilExport($request, $actor);
        }

        return $request->refresh();
    }

    public function fulfilExport(PrivacyRequest $request, ?User $actor = null): void
    {
        $user = $request->user ?? throw new InvalidArgumentException('The account no longer exists.');
        $path = 'privacy/'.$request->reference.'.json.enc';
        Storage::disk('local')->put($path, Crypt::encryptString((string) json_encode($this->exporter->export($user), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)));

        $request->forceFill([
            'status' => PrivacyRequest::COMPLETED,
            'file_path' => $path,
            'file_expires_at' => now()->addDays(self::DOWNLOAD_DAYS),
            'response' => 'Your data is ready. Download it from Security & privacy within '.self::DOWNLOAD_DAYS.' days.',
            'handled_by' => $actor?->id,
            'completed_at' => now(),
        ])->save();
        $this->audit->record('privacy.export_ready', $user, null, ['reference' => $request->reference], $actor);
    }

    public function download(PrivacyRequest $request, User $by): string
    {
        if (! $request->downloadable() || $request->file_path === null) {
            throw new InvalidArgumentException('This download has expired. Ask for a new copy.');
        }

        $this->audit->record('privacy.export_downloaded', $request->user, null, ['reference' => $request->reference], $by);

        return Crypt::decryptString((string) Storage::disk('local')->get($request->file_path));
    }

    public function completeDeletion(PrivacyRequest $request, string $response, User $staff, bool $acceptWarnings): void
    {
        $user = $this->pending($request, PrivacyRequest::DELETE)->user ?? throw new InvalidArgumentException('The account no longer exists.');
        $blockers = $this->anonymizer->blockers($user);

        if (array_filter($blockers, fn (array $b): bool => $b['hard']) !== []) {
            throw new InvalidArgumentException('Resolve the items marked "must fix" first.');
        }

        if ($blockers !== [] && ! $acceptWarnings) {
            throw new InvalidArgumentException('Check the box to confirm you have read the warnings.');
        }

        DB::transaction(function () use ($request, $user, $response, $staff): void {
            $this->anonymizer->anonymize($user);
            $request->forceFill(['status' => PrivacyRequest::COMPLETED, 'response' => $response, 'handled_by' => $staff->id, 'completed_at' => now()])->save();
        });
        $this->audit->record('privacy.deleted', $user, $response, ['reference' => $request->reference, 'kept' => Anonymizer::KEPT], $staff);
    }

    public function deny(PrivacyRequest $request, string $response, User $staff): void
    {
        $this->pending($request, null);
        $request->forceFill(['status' => PrivacyRequest::DENIED, 'response' => $response, 'handled_by' => $staff->id, 'completed_at' => now()])->save();
        $this->audit->record('privacy.denied', $request->user, $response, ['reference' => $request->reference], $staff);
    }

    public function extend(PrivacyRequest $request, string $reason, User $staff): void
    {
        $this->pending($request, null);

        if ($request->extended_to !== null) {
            throw new InvalidArgumentException('This request has already been extended once.');
        }

        $to = $request->jurisdiction === PrivacyRequest::UK_GDPR ? $request->due_on->addMonthsNoOverflow(2) : $request->due_on->addDays(45);
        $request->forceFill(['extended_to' => $to, 'extension_reason' => $reason])->save();
        $this->audit->record('privacy.extended', $request->user, $reason, ['reference' => $request->reference, 'to' => $to->toDateString()], $staff);
    }

    /** UK GDPR when the person's latest address is in the UK; otherwise the CCPA timetable (the stricter US rule CNG follows for everyone). */
    public function jurisdiction(User $user): string
    {
        $memberId = $user->member?->id;
        $country = $memberId === null ? null : (
            DB::table('tax_forms')->where('member_id', $memberId)->latest('id')->value('country')
            ?? json_decode((string) DB::table('orders')->where('member_id', $memberId)->whereNotNull('ship_to')->latest('id')->value('ship_to'), true)['country'] ?? null
        );

        return in_array(strtoupper((string) $country), ['GB', 'UK'], true) ? PrivacyRequest::UK_GDPR : PrivacyRequest::CCPA;
    }

    public function overdue(): int
    {
        $today = $this->clock->today()->toDateString();

        return PrivacyRequest::query()->where('status', PrivacyRequest::RECEIVED)
            ->where(fn ($q) => $q->whereNull('extended_to')->where('due_on', '<', $today)->orWhere('extended_to', '<', $today))->count();
    }

    private function pending(PrivacyRequest $request, ?string $type): PrivacyRequest
    {
        if ($request->status !== PrivacyRequest::RECEIVED || ($type !== null && $request->type !== $type)) {
            throw new InvalidArgumentException('This request is already closed.');
        }

        return $request;
    }
}
