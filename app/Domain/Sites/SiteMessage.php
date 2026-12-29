<?php

declare(strict_types=1);

namespace App\Domain\Sites;

use Illuminate\Database\Eloquent\Model;

/**
 * Sprint 29b · One approved piece of website wording members can choose.
 *
 * @property int $id
 * @property string $slot
 * @property string $language
 * @property string $text
 * @property bool $active
 * @property int $sort
 * @property int|null $created_by
 */
final class SiteMessage extends Model
{
    protected $guarded = ['id'];

    protected $attributes = ['active' => true, 'sort' => 0];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'sort' => 'integer'];
    }
}
