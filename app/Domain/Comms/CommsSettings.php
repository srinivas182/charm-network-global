<?php

declare(strict_types=1);

namespace App\Domain\Comms;

use App\Domain\Settings\PlatformSetting;
use App\Models\User;
use App\Support\Audit\AuditLogger;

/** Who may broadcast and host, and how often. Changed by staff with an audited reason. */
final class CommsSettings
{
    public const DEFAULTS = [
        'min_directs' => 1,          // personal enrollees needed to broadcast or host (TO BE CONFIRMED by CNG)
        'weekly_limit' => 2,         // broadcasts per leader per 7 days
        'leader_in_person' => true,  // leaders may host in-person events (TO BE CONFIRMED by CNG)
    ];

    public function __construct(private readonly AuditLogger $audit) {}

    /** @return array{min_directs: int, weekly_limit: int, leader_in_person: bool} */
    public function get(): array
    {
        $setting = PlatformSetting::query()->find('comms');
        $v = $setting === null ? [] : $setting->value;

        return ['min_directs' => (int) ($v['min_directs'] ?? self::DEFAULTS['min_directs']), 'weekly_limit' => (int) ($v['weekly_limit'] ?? self::DEFAULTS['weekly_limit']),
            'leader_in_person' => (bool) ($v['leader_in_person'] ?? self::DEFAULTS['leader_in_person'])];
    }

    /** @param  array{min_directs: int, weekly_limit: int, leader_in_person: bool}  $values */
    public function save(array $values, string $reason, User $actor): void
    {
        $before = $this->get();
        $after = ['min_directs' => max(0, min(50, $values['min_directs'])), 'weekly_limit' => max(1, min(14, $values['weekly_limit'])), 'leader_in_person' => $values['leader_in_person']];
        PlatformSetting::query()->updateOrCreate(['key' => 'comms'], ['value' => $after]);
        $this->audit->record('comms.settings_changed', 'comms', $reason, ['before' => $before, 'after' => $after], $actor);
    }
}
