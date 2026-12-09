<?php

declare(strict_types=1);

namespace App\Domain\Admin;

use App\Domain\Members\Member;
use App\Domain\Members\MemberRegistrar;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * One-time platform setup, safe to run again:
 * default staff roles, and the root member (3333) owned by the Owner user.
 */
final class PlatformInstaller
{
    public function __construct(private readonly MemberRegistrar $registrar) {}

    public function installRoles(): void
    {
        foreach (StaffRole::defaults() as $slug => $role) {
            StaffRole::query()->firstOrCreate(['slug' => $slug], [
                'name' => $role['name'],
                'capabilities' => array_map(fn (Capability $c): string => $c->value, $role['capabilities']),
                'is_system' => $slug === StaffRole::OWNER,
            ]);
        }
    }

    public function installRoot(string $name, string $email, ?string $phoneE164, int $rootId): Member
    {
        $this->installRoles();

        $existing = Member::query()->find($rootId);
        if ($existing !== null) {
            return $existing;
        }

        return DB::transaction(function () use ($name, $email, $phoneE164, $rootId): Member {
            $owner = StaffRole::query()->where('slug', StaffRole::OWNER)->firstOrFail();

            $user = User::query()->firstOrNew(['email' => strtolower($email)]);
            $user->forceFill([
                'name' => $name,
                'password' => $user->exists ? $user->password : bcrypt(bin2hex(random_bytes(16))),
                'email_verified_at' => $user->email_verified_at ?? now(),
                'phone_e164' => $phoneE164,
                'phone_verified_at' => null, // verified by SMS at first sign-in
                'staff_role_id' => $owner->id,
            ])->save();

            return $this->registrar->registerRoot($user, $rootId);
        });
    }
}
