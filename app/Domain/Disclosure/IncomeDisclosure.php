<?php

declare(strict_types=1);

namespace App\Domain\Disclosure;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One Income Disclosure Statement. A draft can be rebuilt; once published its figures
 * and text are frozen and it gets a version that members acknowledge at join.
 *
 * @property int $id
 * @property string $label
 * @property CarbonImmutable $period_start
 * @property CarbonImmutable $period_end
 * @property string $status
 * @property string|null $version
 * @property array<string, mixed> $figures
 * @property string $statement_text
 * @property bool $include_purchases
 * @property int|null $built_by
 * @property CarbonImmutable $built_at
 * @property int|null $published_by
 * @property CarbonImmutable|null $published_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User|null $publisher
 */
final class IncomeDisclosure extends Model
{
    public const DRAFT = 'draft';

    public const PUBLISHED = 'published';

    public const SUPERSEDED = 'superseded';

    /** Placeholder kept in the text until counsel approves the wording; publishing is refused while it is there. */
    public const COUNSEL_MARKER = '[TO BE CONFIRMED by counsel]';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'period_start' => 'immutable_date',
            'period_end' => 'immutable_date',
            'figures' => 'array',
            'include_purchases' => 'boolean',
            'built_at' => 'immutable_datetime',
            'published_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    public function isDraft(): bool
    {
        return $this->status === self::DRAFT;
    }

    /** The statement members see now: the most recently published one. */
    public static function current(): ?self
    {
        return self::query()->where('status', self::PUBLISHED)->latest('published_at')->latest('id')->first();
    }

    public static function defaultText(): string
    {
        return 'The figures below show what members of Charm Network Global actually earned in commissions during the period, '
            .'taken directly from our commission records. They include every member, including those who earned nothing. '
            .'They are not a promise or a guarantee of what you will earn. Your results depend on your own effort, skills, and many other factors. '
            ."Earnings shown are before any business expenses, such as your Books Package and membership, which are shown separately.\n\n"
            .self::COUNSEL_MARKER.' Final legal wording to be supplied by CNG\'s counsel.';
    }
}
