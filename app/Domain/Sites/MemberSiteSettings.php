<?php

declare(strict_types=1);

namespace App\Domain\Sites;

use App\Domain\Settings\PlatformSetting;
use App\Models\User;
use App\Support\Audit\AuditLogger;

/**
 * Sprint 24a · How member websites go live. By default members publish instantly; the claim
 * checker blocks risky wording at publish time. CNG can switch back to reviewing each member's
 * first website (TO BE CONFIRMED by William; default off).
 */
final class MemberSiteSettings
{
    public const KEY = 'member_sites';

    public function __construct(private readonly AuditLogger $audit) {}

    public function reviewFirstSite(): bool
    {
        $saved = (array) (PlatformSetting::query()->find(self::KEY)->value ?? []);

        return ($saved['review_first_site'] ?? false) === true;
    }

    public function setReviewFirstSite(bool $on, string $reason, User $actor): void
    {
        $before = $this->reviewFirstSite();
        PlatformSetting::query()->updateOrCreate(['key' => self::KEY], ['value' => ['review_first_site' => $on]]);
        $this->audit->record('site.settings_changed', self::KEY, $reason, ['review_first_site' => ['from' => $before, 'to' => $on]], $actor);
    }
}
