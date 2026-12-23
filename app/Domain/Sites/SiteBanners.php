<?php

declare(strict_types=1);

namespace App\Domain\Sites;

use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Clock\PlatformClock;
use InvalidArgumentException;

/** Sprint 25g · Staff keep the banner library on A19. Every change is audited; wording is checked for claims. */
final class SiteBanners
{
    public function __construct(private readonly AuditLogger $audit, private readonly ClaimChecker $checker, private readonly PlatformClock $clock) {}

    /**
     * Banners a member can pick (and websites show) today, in a language, keyed by id (ids start
     * at 1, so the JSON is always an object keyed by id).
     *
     * @return array<int, array{id: int, title: string, text: string, tone: string, cta: string|null}>
     */
    public function showing(string $language): array
    {
        $today = $this->clock->today();
        $out = [];
        foreach (SiteBanner::query()->orderBy('sort')->orderBy('id')->get() as $b) {
            if ($b->showing($today)) {
                $out[$b->id] = $b->in($language);
            }
        }

        return $out;
    }

    /**
     * @param  array{title_en: string, title_es: string|null, text_en: string, text_es: string|null, tone: string, cta: string|null, active: bool, starts_on: string|null, ends_on: string|null}  $data
     * @return list<array{field: string, category: string, phrase: string}> wording the claim checker flagged (saving is refused)
     */
    public function save(?SiteBanner $banner, array $data, string $reason, User $actor): array
    {
        $texts = array_filter(['title.en' => $data['title_en'], 'title.es' => (string) $data['title_es'], 'text.en' => $data['text_en'], 'text.es' => (string) $data['text_es']]);
        $flags = $this->checker->check($texts);
        if ($flags !== []) {
            return $flags;
        }
        if (! in_array($data['tone'], SiteBanner::TONES, true) || ($data['cta'] !== null && ! in_array($data['cta'], SiteLibrary::CTAS, true))) {
            throw new InvalidArgumentException('Choose a style and a button from the list.');
        }

        $before = $banner?->only(['title', 'text', 'tone', 'cta', 'active', 'starts_on', 'ends_on']);
        $banner ??= new SiteBanner(['sort' => (int) SiteBanner::query()->max('sort') + 1]);
        $banner->fill([
            'title' => ['en' => trim($data['title_en']), 'es' => trim((string) $data['title_es'])],
            'text' => ['en' => trim($data['text_en']), 'es' => trim((string) $data['text_es'])],
            'tone' => $data['tone'], 'cta' => $data['cta'], 'active' => $data['active'],
            'starts_on' => $data['starts_on'], 'ends_on' => $data['ends_on'],
        ])->save();

        $this->audit->record($before === null ? 'site_banner.created' : 'site_banner.changed', $banner, $reason,
            ['before' => $before, 'after' => $banner->only(['title', 'text', 'tone', 'cta', 'active', 'starts_on', 'ends_on'])], $actor);

        return [];
    }
}
