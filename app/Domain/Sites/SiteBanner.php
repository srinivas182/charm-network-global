<?php

declare(strict_types=1);

namespace App\Domain\Sites;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Sprint 25g · A banner or message approved by CNG for member websites.
 *
 * @property int $id
 * @property array{en: string, es: string} $title
 * @property array{en: string, es: string} $text
 * @property string $tone
 * @property string|null $cta
 * @property bool $active
 * @property CarbonImmutable|null $starts_on
 * @property CarbonImmutable|null $ends_on
 * @property int $sort
 */
final class SiteBanner extends Model
{
    public const TONES = ['accent', 'dark', 'light', 'celebrate'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['title' => 'array', 'text' => 'array', 'active' => 'boolean', 'starts_on' => 'immutable_date', 'ends_on' => 'immutable_date', 'sort' => 'integer'];
    }

    /** Shown on websites today: active and inside its dates. */
    public function showing(CarbonImmutable $today): bool
    {
        return $this->active && ($this->starts_on === null || $this->starts_on->lessThanOrEqualTo($today)) && ($this->ends_on === null || $this->ends_on->greaterThanOrEqualTo($today));
    }

    /** @return array{id: int, title: string, text: string, tone: string, cta: string|null} */
    public function in(string $language): array
    {
        $pick = fn (array $t): string => (string) (($language === 'es' && ($t['es'] ?? '') !== '') ? $t['es'] : ($t['en'] ?? ''));

        return ['id' => $this->id, 'title' => $pick($this->title), 'text' => $pick($this->text), 'tone' => $this->tone, 'cta' => $this->cta];
    }
}
