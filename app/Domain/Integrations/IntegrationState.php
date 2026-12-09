<?php

declare(strict_types=1);

namespace App\Domain\Integrations;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $provider
 * @property string $active_mode
 * @property CarbonImmutable|null $live_since
 */
final class IntegrationState extends Model
{
    protected $table = 'integration_states';

    protected $primaryKey = 'provider';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['live_since' => 'immutable_datetime'];
    }
}
