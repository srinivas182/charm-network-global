<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Members\Member;
use App\Domain\Privacy\Anonymizer;
use App\Domain\Privacy\DataRetention;
use App\Domain\Privacy\PrivacyRequest;
use App\Domain\Privacy\PrivacyRequests;
use App\Models\User;
use App\Support\Clock\PlatformClock;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** A13 · Privacy requests (CCPA / UK GDPR): due dates, copies, deletions, denials, extensions. */
final class PrivacyController
{
    public function index(Request $request, Anonymizer $anonymizer, PlatformClock $clock): Response
    {
        $filter = in_array($request->query('filter'), ['open', 'closed'], true) ? (string) $request->query('filter') : 'open';
        $today = $clock->today();

        $requests = PrivacyRequest::query()->with(['user:id,name,email,staff_role_id,anonymized_at', 'handler:id,name'])
            ->when($filter === 'open', fn ($q) => $q->where('status', PrivacyRequest::RECEIVED)->orderBy('due_on'))
            ->when($filter === 'closed', fn ($q) => $q->where('status', '!=', PrivacyRequest::RECEIVED)->latest('completed_at'))
            ->limit(100)->get();

        return Inertia::render('admin/privacy', [
            'filter' => $filter,
            'requests' => $requests->map(fn (PrivacyRequest $r): array => [
                'id' => $r->id,
                'reference' => $r->reference,
                'type' => $r->type,
                'status' => $r->status,
                'jurisdiction' => $r->jurisdiction,
                'verifiedBy' => $r->verified_by,
                'person' => $r->user === null ? null : ['name' => $r->user->name, 'email' => $r->user->email, 'memberId' => $r->member_id],
                'receivedAt' => $r->created_at?->toIso8601String(),
                'dueOn' => $r->deadline()->toDateString(),
                'daysLeft' => (int) $today->diffInDays($r->deadline(), false),
                'extended' => $r->extended_to !== null,
                'response' => $r->response,
                'handledBy' => $r->handler?->name,
                'completedAt' => $r->completed_at?->toIso8601String(),
                'blockers' => $r->type === PrivacyRequest::DELETE && $r->status === PrivacyRequest::RECEIVED && $r->user !== null ? $anonymizer->blockers($r->user) : [],
            ])->all(),
            'kept' => Anonymizer::KEPT,
            'retention' => [
                'policy' => collect(app(DataRetention::class)->policy())->map(fn (?int $days, string $key): array => [
                    'label' => DataRetention::LABELS[$key],
                    'days' => $days,
                    'always' => $key === 'privacy_exports',
                ])->values()->all(),
                'lastRun' => Cache::get('retention.last_run'),
            ],
            'counts' => [
                'open' => PrivacyRequest::query()->where('status', PrivacyRequest::RECEIVED)->count(),
                'overdue' => app(PrivacyRequests::class)->overdue(),
            ],
        ]);
    }

    /** A request received by email or phone; staff have checked who is asking. */
    public function store(Request $request, PrivacyRequests $requests): RedirectResponse
    {
        $data = $request->validate([
            'member_id' => ['required', 'integer', 'exists:members,id'],
            'type' => ['required', Rule::in([PrivacyRequest::EXPORT, PrivacyRequest::DELETE])],
        ]);
        $member = Member::query()->with('user')->findOrFail((int) $data['member_id']);

        try {
            $req = $requests->open($member->user, (string) $data['type'], 'staff', $this->user($request));
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['type' => $e->getMessage()]);
        }

        return back()->with('status', "Request {$req->reference} logged.");
    }

    public function complete(Request $request, PrivacyRequest $privacyRequest, PrivacyRequests $requests): RedirectResponse
    {
        $data = $request->validate([
            'response' => ['required', 'string', 'min:10', 'max:2000'],
            'accept_warnings' => ['boolean'],
        ]);

        try {
            $requests->completeDeletion($privacyRequest, (string) $data['response'], $this->user($request), (bool) ($data['accept_warnings'] ?? false));
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['response' => $e->getMessage()]);
        }

        return back()->with('status', "Request {$privacyRequest->reference}: personal data deleted.");
    }

    public function deny(Request $request, PrivacyRequest $privacyRequest, PrivacyRequests $requests): RedirectResponse
    {
        $data = $request->validate(['response' => ['required', 'string', 'min:10', 'max:2000']]);

        try {
            $requests->deny($privacyRequest, (string) $data['response'], $this->user($request));
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['response' => $e->getMessage()]);
        }

        return back()->with('status', "Request {$privacyRequest->reference} answered.");
    }

    public function extend(Request $request, PrivacyRequest $privacyRequest, PrivacyRequests $requests): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:500']]);

        try {
            $requests->extend($privacyRequest, (string) $data['reason'], $this->user($request));
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['reason' => $e->getMessage()]);
        }

        return back()->with('status', 'Extended. Tell the member why, as the law requires.');
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
