<?php

declare(strict_types=1);

namespace App\Support\Audit;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Writes audit records. Every admin action, override, refund, security event
 * and privacy request goes through here.
 *
 * Usage: app(AuditLogger::class)->record('refund.issued', $order, reason: 'Customer request', meta: [...]);
 */
final class AuditLogger
{
    public function __construct(private readonly ?Request $request = null) {}

    /**
     * @param  array<string, mixed>  $meta
     */
    public function record(
        string $action,
        Model|string|null $target = null,
        ?string $reason = null,
        array $meta = [],
        ?Authenticatable $actor = null,
    ): AuditLog {
        $actor ??= $this->request?->user();

        [$targetType, $targetId] = match (true) {
            $target instanceof Model => [$target->getMorphClass(), (string) $target->getKey()],
            is_string($target) => [$target, null],
            default => [null, null],
        };

        return AuditLog::create([
            'actor_type' => $actor === null ? 'system' : 'user',
            'actor_id' => $actor?->getAuthIdentifier(),
            'action' => $action,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'reason' => $reason,
            'meta' => $meta === [] ? null : $meta,
            'ip' => $this->request?->ip(),
            'user_agent' => $this->request === null ? null : substr((string) $this->request->userAgent(), 0, 255),
        ]);
    }
}
