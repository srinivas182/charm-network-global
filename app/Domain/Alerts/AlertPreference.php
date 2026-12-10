<?php

declare(strict_types=1);

namespace App\Domain\Alerts;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $user_id
 * @property string $type
 * @property bool $email
 * @property bool $sms
 * @property bool $push
 */
final class AlertPreference extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['email' => 'boolean', 'sms' => 'boolean', 'push' => 'boolean'];
    }
}
