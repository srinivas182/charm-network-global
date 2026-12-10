<?php

declare(strict_types=1);

namespace App\Domain\Recognition;

use App\Domain\Settings\PlatformSetting;
use App\Models\User;
use App\Support\Audit\AuditLogger;

/** Recognition settings, changed by staff with an audited reason. */
final class RecognitionSettings
{
    /** The company-wide wall is off until CNG decides it wants one (TO BE CONFIRMED). CP ranks are never shown in celebrations. */
    public const DEFAULTS = ['company_wall' => false];

    public function __construct(private readonly AuditLogger $audit) {}

    /** @return array{company_wall: bool} */
    public function get(): array
    {
        $setting = PlatformSetting::query()->find('recognition');

        return ['company_wall' => (bool) (($setting === null ? [] : $setting->value)['company_wall'] ?? self::DEFAULTS['company_wall'])];
    }

    public function save(bool $companyWall, string $reason, User $actor): void
    {
        $before = $this->get();
        PlatformSetting::query()->updateOrCreate(['key' => 'recognition'], ['value' => ['company_wall' => $companyWall]]);
        $this->audit->record('recognition.settings_changed', 'recognition', $reason, ['before' => $before, 'after' => ['company_wall' => $companyWall]], $actor);
    }
}
