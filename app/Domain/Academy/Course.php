<?php

declare(strict_types=1);

namespace App\Domain\Academy;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An Academy course: a short series of lessons. Titles and texts are kept per language.
 *
 * @property int $id
 * @property string $slug
 * @property array<string, string> $title
 * @property array<string, string> $summary
 * @property string $path
 * @property int $position
 * @property string $status
 * @property bool $required
 * @property list<array{field: string, category: string, phrase: string}>|null $flags
 * @property CarbonImmutable|null $published_at
 * @property CarbonImmutable|null $updated_at
 */
final class Course extends Model
{
    public const DRAFT = 'draft';

    public const PUBLISHED = 'published';

    /** Learning paths, in the order members see them. */
    public const PATHS = ['start' => 'First 7 days', 'compliance' => 'Sharing honestly', 'general' => 'More to learn'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['title' => 'array', 'summary' => 'array', 'flags' => 'array', 'required' => 'boolean',
            'published_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }

    /** @return HasMany<Lesson, $this> */
    public function lessons(): HasMany
    {
        return $this->hasMany(Lesson::class)->orderBy('position')->orderBy('id');
    }

    public function isPublished(): bool
    {
        return $this->status === self::PUBLISHED;
    }

    /** @param  array<string, string>  $texts */
    public static function pick(array $texts, string $locale): string
    {
        return ($texts[$locale] ?? '') !== '' ? $texts[$locale] : ($texts['en'] ?? '');
    }
}
