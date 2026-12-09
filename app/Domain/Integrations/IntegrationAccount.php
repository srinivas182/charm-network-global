<?php

declare(strict_types=1);

namespace App\Domain\Integrations;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Keys for one provider in one mode. `values` is encrypted with the application key.
 *
 * @property array<string, string>|null $values
 * @property int $id
 * @property string $provider
 * @property string $mode
 * @property CarbonImmutable|null $tested_at
 * @property bool|null $test_passed
 * @property string|null $test_message
 */
final class IntegrationAccount extends Model
{
    protected $table = 'integration_accounts';

    protected $guarded = ['id'];

    protected $hidden = ['values'];

    protected function casts(): array
    {
        return [
            'values' => 'encrypted:array',
            'tested_at' => 'immutable_datetime',
            'test_passed' => 'boolean',
        ];
    }
}
