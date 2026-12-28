<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Admin\Capability;
use App\Domain\Admin\StaffRole;
use App\Domain\Security\PhoneNumber;
use App\Http\Auth\DeviceRecognizer;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A14 · Staff roles. Owner only. Every change is audited. Owner-only
 * capabilities (move members, overrides, comp-plan changes, staff) can never
 * be granted to other roles, and at least one enabled Owner always remains.
 */
final class StaffController
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(): Response
    {
        $roles = StaffRole::query()->withCount('users')->orderByDesc('is_system')->orderBy('id')->get();

        return Inertia::render('admin/staff', [
            'capabilities' => array_map(fn (Capability $c): array => [
                'value' => $c->value,
                'label' => $c->label(),
                'ownerOnly' => $c->isOwnerOnly(),
            ], Capability::cases()),
            'roles' => $roles->map(fn (StaffRole $r): array => [
                'id' => $r->id,
                'slug' => $r->slug,
                'name' => $r->name,
                'capabilities' => $r->isOwner() ? Capability::values() : $r->capabilities,
                'isOwner' => $r->isOwner(),
                'users' => (int) $r->getAttribute('users_count'),
            ])->all(),
            'staff' => User::query()->whereNotNull('staff_role_id')->with('staffRole:id,name')->orderBy('name')->get()
                ->map(fn (User $u): array => [
                    'id' => $u->id,
                    'name' => $u->name,
                    'email' => $u->email,
                    'role' => $u->staffRole?->name,
                    'roleId' => $u->staff_role_id,
                    'twoFactor' => $u->hasVerifiedPhone(),
                    'disabled' => $u->isDisabled(),
                    'lastLoginAt' => $u->last_login_at?->toIso8601String(),
                ])->all(),
        ]);
    }

    public function updateRole(Request $request, StaffRole $role): RedirectResponse
    {
        if ($role->isOwner()) {
            throw ValidationException::withMessages(['capabilities' => 'The Owner role always has every permission.']);
        }

        $data = $request->validate([
            'capabilities' => ['present', 'array'],
            'capabilities.*' => [Rule::in(Capability::values())],
        ]);

        $requested = array_values(array_unique($data['capabilities']));
        $ownerOnly = array_filter($requested, fn (string $c): bool => Capability::from($c)->isOwnerOnly());

        if ($ownerOnly !== []) {
            throw ValidationException::withMessages(['capabilities' => 'Only the Owner can move members, set overrides, change the comp plan, or manage staff.']);
        }

        $before = $role->capabilities;
        $role->capabilities = $requested;
        $role->save();

        $this->audit->record('staff.role_permissions_changed', $role, meta: ['before' => $before, 'after' => $role->capabilities]);

        return back()->with('status', "{$role->name} permissions saved.");
    }

    public function storeRole(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:60']]);
        $slug = Str::slug($data['name']);

        if ($slug === '' || StaffRole::query()->where('slug', $slug)->exists()) {
            throw ValidationException::withMessages(['name' => 'A role with this name already exists.']);
        }

        $role = StaffRole::create(['slug' => $slug, 'name' => $data['name'], 'capabilities' => [Capability::ViewDashboard->value]]);
        $this->audit->record('staff.role_created', $role);

        return back()->with('status', "Role {$role->name} created.");
    }

    public function invite(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'lowercase', 'email:rfc', 'max:191', Rule::unique('users', 'email')],
            'phone' => ['nullable', 'string', 'max:25'],
            'role_id' => ['required', 'integer', 'exists:staff_roles,id'],
        ]);

        $phone = null;
        if (! empty($data['phone'])) {
            $phone = PhoneNumber::normalise($data['phone']) ?? throw ValidationException::withMessages(['phone' => 'Enter a mobile number with its country code.']);
            if (User::query()->where('phone_e164', $phone)->exists()) {
                throw ValidationException::withMessages(['phone' => 'This phone number is already linked to an account.']);
            }
        }

        $role = StaffRole::query()->findOrFail((int) $data['role_id']);
        if ($role->isOwner()) {
            throw ValidationException::withMessages(['role_id' => 'Invite as another role first; ownership is transferred deliberately.']);
        }

        $user = new User(['name' => $data['name'], 'email' => $data['email'], 'password' => Str::password(32)]);
        $user->forceFill(['phone_e164' => $phone, 'staff_role_id' => $role->id, 'email_verified_at' => now()])->save();

        Password::sendResetLink(['email' => $user->email]);
        $this->audit->record('staff.invited', $user, meta: ['role' => $role->slug]);

        return back()->with('status', "Invitation sent to {$user->email}. They set a password and verify their phone at first sign-in.");
    }

    public function updateStaff(Request $request, User $user, DeviceRecognizer $devices): RedirectResponse
    {
        abort_if($user->staff_role_id === null, 404);

        $data = $request->validate([
            'role_id' => ['nullable', 'integer', 'exists:staff_roles,id'],
            'disabled' => ['nullable', 'boolean'],
            'reason' => ['required', 'string', 'min:3', 'max:300'],
        ]);

        DB::transaction(function () use ($user, $data, $request, $devices): void {
            $owner = StaffRole::query()->where('slug', StaffRole::OWNER)->firstOrFail();
            $becomesNonOwner = isset($data['role_id']) && (int) $data['role_id'] !== $owner->id;
            $disabling = ($data['disabled'] ?? false) === true;

            if ($user->staff_role_id === $owner->id && ($becomesNonOwner || $disabling)) {
                $otherOwners = User::query()->where('staff_role_id', $owner->id)->whereNull('disabled_at')->whereKeyNot($user->id)->lockForUpdate()->count();
                if ($otherOwners === 0) {
                    throw ValidationException::withMessages(['role_id' => 'At least one active Owner must remain.']);
                }
            }

            if (isset($data['role_id']) && (int) $data['role_id'] === $owner->id && $user->staff_role_id !== $owner->id) {
                throw ValidationException::withMessages(['role_id' => 'Ownership changes are handled by MCS with the client, not from this screen.']);
            }

            if ($user->is($request->user()) && $disabling) {
                throw ValidationException::withMessages(['disabled' => 'You cannot disable your own account.']);
            }

            $before = ['role_id' => $user->staff_role_id, 'disabled' => $user->isDisabled()];

            if (isset($data['role_id'])) {
                $user->staff_role_id = (int) $data['role_id'];
            }

            if (array_key_exists('disabled', $data) && $data['disabled'] !== null) {
                $user->disabled_at = $data['disabled'] ? now() : null;
                if ($data['disabled']) {
                    $user->setRememberToken(Str::random(60));
                    $devices->revokeTrust($user);
                }
            }

            $user->save();
            $this->audit->record('staff.updated', $user, $data['reason'], ['before' => $before, 'after' => ['role_id' => $user->staff_role_id, 'disabled' => $user->isDisabled()]]);
        });

        return back()->with('status', "{$user->name} updated.");
    }
}
