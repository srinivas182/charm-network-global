<?php

declare(strict_types=1);

namespace App\Domain\Webhooks;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An address CNG sends signed events to. The signing secret is encrypted at rest.
 *
 * @property int $id
 * @property string $name
 * @property string $url
 * @property string $secret
 * @property list<string> $events
 * @property bool $include_contact
 * @property bool $active
 * @property CarbonImmutable|null $failing_since
 */
final class WebhookEndpoint extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['secret'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['secret' => 'encrypted', 'events' => 'array', 'include_contact' => 'boolean', 'active' => 'boolean', 'failing_since' => 'immutable_datetime'];
    }

    /** @return HasMany<WebhookDelivery, $this> */
    public function deliveries(): HasMany
    {
        return $this->hasMany(WebhookDelivery::class);
    }
}
