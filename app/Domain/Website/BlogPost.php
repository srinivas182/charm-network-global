<?php

declare(strict_types=1);

namespace App\Domain\Website;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A blog post (A26). Content per language: {en: {title, excerpt, body, seo_title, seo_description}, es: {...}|null}.
 *
 * @property int $id
 * @property string $slug
 * @property string|null $category
 * @property string $author_name
 * @property string|null $cover
 * @property array<string, mixed> $draft
 * @property array<string, mixed>|null $published
 * @property Carbon|null $published_at
 * @property int|null $updated_by
 * @property Carbon $updated_at
 */
final class BlogPost extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'draft' => 'array',
            'published' => 'array',
            'published_at' => 'datetime',
        ];
    }

    public function isPublished(): bool
    {
        return $this->published !== null;
    }

    public function hasUnpublishedChanges(): bool
    {
        return $this->published === null || $this->published !== $this->draft;
    }

    public function title(): string
    {
        $en = $this->draft['en'] ?? [];

        return is_array($en) ? (string) ($en['title'] ?? $this->slug) : $this->slug;
    }
}
