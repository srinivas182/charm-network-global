<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Genealogy\GenealogyRepository;
use App\Domain\Members\Member;
use App\Domain\Security\PhoneNumber;
use App\Http\Presenters\MemberPresenter;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** A2 · Members — search, filter and see one member's full status. */
final class MembersController
{
    public const STATUSES = [Member::STATUS_PENDING, Member::STATUS_ACTIVE, Member::STATUS_DORMANT, Member::STATUS_FORFEITED, Member::STATUS_CANCELLED];

    public function __construct(private readonly GenealogyRepository $genealogy) {}

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:'.implode(',', self::STATUSES)],
            'member' => ['nullable', 'integer'],
        ]);

        $members = Member::query()
            ->with('user:id,name,email')
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when(trim((string) ($filters['q'] ?? '')) !== '', function ($q) use ($filters): void {
                $term = trim((string) $filters['q']);
                $like = '%'.addcslashes($term, '%_\\').'%';
                $phone = PhoneNumber::normalise($term);

                $q->where(function ($q) use ($term, $like, $phone): void {
                    if (ctype_digit($term)) {
                        $q->orWhere('id', (int) $term);
                    }
                    $q->orWhere('legacy_ref', $term) // the member's number in CNG's earlier system
                        ->orWhere('username', 'like', strtolower($like))
                        ->orWhereHas('user', function ($u) use ($like, $phone): void {
                            $u->where('name', 'like', $like)->orWhere('email', 'like', $like);
                            if ($phone !== null) {
                                $u->orWhere('phone_e164', $phone);
                            }
                        });
                });
            })
            ->orderBy('id')
            ->paginate(25)
            ->withQueryString();

        return Inertia::render('admin/members', [
            'filters' => ['q' => $filters['q'] ?? '', 'status' => $filters['status'] ?? ''],
            'statuses' => self::STATUSES,
            'members' => [
                'items' => collect($members->items())->map(fn (Member $m): array => array_merge(MemberPresenter::node($m), ['email' => $this->maskEmail($m->user->email)]))->all(),
                'page' => $members->currentPage(),
                'lastPage' => $members->lastPage(),
                'total' => $members->total(),
            ],
            'selected' => isset($filters['member']) ? $this->detail((int) $filters['member']) : null,
            'canViewGenealogy' => Gate::allows('members.view'),
            'otherAccount' => $members->total() === 0 ? $this->otherAccount((string) ($filters['q'] ?? '')) : null,
        ]);
    }

    /** @return array<string, mixed>|null */
    private function detail(int $id): ?array
    {
        $member = Member::query()->with(['user', 'sponsor.user:id,name'])->find($id);

        if ($member === null) {
            return null;
        }

        return array_merge(MemberPresenter::node($member), [
            'email' => $this->maskEmail($member->user->email),
            'phone' => $member->user->phone_e164 === null ? null : PhoneNumber::mask($member->user->phone_e164),
            'phoneVerified' => $member->user->phone_verified_at !== null,
            'emailVerified' => $member->user->email_verified_at !== null,
            'sponsor' => $member->sponsor === null ? null : ['id' => $member->sponsor->id, 'name' => $member->sponsor->user->name],
            'annualPlan' => $member->annual_plan,
            'levels' => $this->genealogy->levelCounts($member->id),
            'teamSize' => $this->genealogy->downlineSize($member->id),
            'lastLoginAt' => $member->user->last_login_at?->toIso8601String(),
        ]);
    }

    /**
     * An email that is "already taken" but finds no member belongs to an account that is not a member
     * (test observation): a sign-up that stopped before payment, or a staff login. Say which.
     */
    private function otherAccount(string $q): ?string
    {
        $q = trim(strtolower($q));
        if (! str_contains($q, '@')) {
            return null;
        }
        $user = User::query()->whereRaw('lower(email) = ?', [$q])->first();
        if ($user === null || $user->member()->exists()) {
            return null;
        }

        return $user->isStaff()
            ? 'This email belongs to a staff account (Staff roles), not a member.'
            : 'This email belongs to a sign-up that was started but never finished (no member ID yet). The person can sign in and finish joining with it.';
    }

    /** Staff who may edit contact details see the full address (test observation); others see it masked. */
    private function maskEmail(string $email): string
    {
        if (Gate::allows('members.edit_contact')) {
            return $email;
        }

        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return Str::substr($local, 0, 1).'•••@'.$domain;
    }
}
