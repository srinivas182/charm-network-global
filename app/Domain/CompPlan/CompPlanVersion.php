<?php

declare(strict_types=1);

namespace App\Domain\CompPlan;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * @property int $id
 * @property string $version
 * @property string $status
 * @property CarbonImmutable|null $effective_at
 * @property array<string, mixed> $settings
 * @property string|null $notes
 * @property int|null $created_by
 * @property CarbonImmutable|null $activated_at
 */
final class CompPlanVersion extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_LIVE = 'live';

    public const STATUS_RETIRED = 'retired';

    protected $table = 'comp_plan_versions';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'settings' => 'array',
            'effective_at' => 'immutable_datetime',
            'activated_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        self::saving(function (self $version): void {
            CompPlanValidator::assertValid($version->settings);

            $original = $version->getOriginal('status');

            // Once live, settings and effective date are frozen; only retiring is allowed.
            if ($version->exists && $original !== self::STATUS_DRAFT && $version->isDirty(['settings', 'effective_at', 'version'])) {
                throw new LogicException("Comp plan {$version->version} is {$original} and cannot be edited. Create a new version.");
            }
        });

        self::deleting(function (self $version): void {
            if ($version->status !== self::STATUS_DRAFT) {
                throw new LogicException('Only draft comp plan versions can be deleted.');
            }
        });
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeLive(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_LIVE);
    }

    public function toPlan(): CompPlan
    {
        return new CompPlan($this->version, $this->settings);
    }
}
