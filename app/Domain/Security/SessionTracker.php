<?php

declare(strict_types=1);

namespace App\Domain\Security;

use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/** Records signed-in sessions and signs out the ones a person ends from Security & privacy. */
final class SessionTracker
{
    /** How often a session's "last active" time is written. */
    public const TOUCH_SECONDS = 300;

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * A key that stays the same for the whole browser session. The session ID itself changes at
     * sign-in, two-step checks and password confirmation, so tracking by it left stale rows that
     * "Sign out other sessions" could not reach.
     */
    public static function key(Session $session): string
    {
        $key = $session->get('session-tracking-key');
        if (! is_string($key) || strlen($key) < 32) {
            $key = Str::random(40);
            $session->put('session-tracking-key', $key);
        }

        return $key;
    }

    public static function hash(string $sessionId): string
    {
        return hash('sha256', $sessionId);
    }

    public function isRevoked(string $sessionId): bool
    {
        return Cache::has('session-revoked:'.self::hash($sessionId));
    }

    /** Writes the session's "last active" time. Returns false if the session was ended elsewhere. */
    public function touch(User $user, string $sessionId, ?string $ip, ?string $userAgent): bool
    {
        $hash = self::hash($sessionId);
        $row = UserSession::query()->firstOrNew(['session_hash' => $hash], ['user_id' => $user->id]);

        if ($row->revoked_at !== null) {
            Cache::put('session-revoked:'.$hash, true, now()->addMinutes((int) config('session.lifetime', 120) + 60));

            return false;
        }

        $row->forceFill([
            'user_id' => $user->id,
            'ip' => $ip,
            'user_agent' => $userAgent === null ? null : substr($userAgent, 0, 255),
            'last_seen_at' => now(),
        ])->save();

        return true;
    }

    /**
     * Active sessions in the last 30 days, current first.
     *
     * @return list<array{id: int, device: string, ip: string|null, lastSeen: string, current: bool}>
     */
    public function list(User $user, string $currentSessionId): array
    {
        $current = self::hash($currentSessionId);

        $rows = UserSession::query()->where('user_id', $user->id)->whereNull('revoked_at')->where('last_seen_at', '>', now()->subDays(30))
            ->orderByDesc('last_seen_at')->limit(20)->get()
            ->map(fn (UserSession $s): array => [
                'id' => $s->id,
                'device' => DeviceName::from((string) $s->user_agent),
                'ip' => $s->ip,
                'lastSeen' => $s->last_seen_at->toIso8601String(),
                'current' => $s->session_hash === $current,
            ])->sortByDesc('current')->all();

        return array_values($rows);
    }

    /** Ends one session, or every session but the current one ($sessionId null). Returns how many. */
    public function revoke(User $user, string $currentSessionId, ?int $sessionId = null, bool $includingThis = false): int
    {
        $current = self::hash($currentSessionId);
        $rows = UserSession::query()->where('user_id', $user->id)->whereNull('revoked_at')
            ->when(! $includingThis, fn ($q) => $q->where('session_hash', '!=', $current))
            ->when($sessionId !== null, fn ($q) => $q->whereKey($sessionId))->get();

        foreach ($rows as $row) {
            $row->forceFill(['revoked_at' => now()])->save();
            Cache::put('session-revoked:'.$row->session_hash, true, now()->addMinutes((int) config('session.lifetime', 120) + 60));
        }

        if ($rows->isNotEmpty()) {
            $user->forceFill(['remember_token' => null])->save(); // "remember me" cookies stop working too
            $this->audit->record('security.sessions_ended', $user, null, ['count' => $rows->count(), 'including_this_device' => $includingThis], $user);
        }

        return $rows->count();
    }
}
