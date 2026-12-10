<?php

declare(strict_types=1);

namespace App\Domain\Academy;

use App\Domain\Settings\PlatformSetting;
use App\Models\User;
use App\Support\Audit\AuditLogger;

/** Academy settings, changed by staff with an audited reason. */
final class AcademySettings
{
    public const DEFAULTS = [
        'pass_mark' => 80,                          // percent needed on a quiz
        'require_compliance_for_website' => false,  // TO BE CONFIRMED by CNG: finish "Sharing honestly" before publishing a website
    ];

    public function __construct(private readonly AuditLogger $audit) {}

    /** @return array{pass_mark: int, require_compliance_for_website: bool} */
    public function get(): array
    {
        $setting = PlatformSetting::query()->find('academy');
        $stored = $setting === null ? [] : $setting->value;

        return ['pass_mark' => (int) ($stored['pass_mark'] ?? self::DEFAULTS['pass_mark']),
            'require_compliance_for_website' => (bool) ($stored['require_compliance_for_website'] ?? self::DEFAULTS['require_compliance_for_website'])];
    }

    /** @param  array{pass_mark: int, require_compliance_for_website: bool}  $values */
    public function save(array $values, string $reason, User $actor): void
    {
        $before = $this->get();
        $after = ['pass_mark' => max(50, min(100, $values['pass_mark'])), 'require_compliance_for_website' => $values['require_compliance_for_website']];
        PlatformSetting::query()->updateOrCreate(['key' => 'academy'], ['value' => $after]);
        $this->audit->record('academy.settings_changed', 'academy', $reason, ['before' => $before, 'after' => $after], $actor);
    }
}
