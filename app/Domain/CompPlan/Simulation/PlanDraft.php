<?php

declare(strict_types=1);

namespace App\Domain\CompPlan\Simulation;

use App\Domain\CompPlan\CompPlan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A proposed comp plan (A10 simulator). Never used for real commissions until it is published
 * as a new plan version.
 *
 * @property int $id
 * @property string $name
 * @property string $base_version
 * @property array<string, mixed> $settings
 * @property string|null $notes
 * @property int|null $created_by
 * @property string|null $published_version
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User|null $creator
 */
final class PlanDraft extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['settings' => 'array', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }

    public function toPlan(): CompPlan
    {
        return new CompPlan('draft-'.$this->id, $this->settings);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<PlanSimulation, $this> */
    public function simulations(): HasMany
    {
        return $this->hasMany(PlanSimulation::class);
    }

    public function isPublished(): bool
    {
        return $this->published_version !== null;
    }
}
