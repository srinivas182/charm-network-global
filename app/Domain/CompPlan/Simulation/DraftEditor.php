<?php

declare(strict_types=1);

namespace App\Domain\CompPlan\Simulation;

use App\Domain\CompPlan\CompPlan;
use App\Domain\CompPlan\CompPlanValidator;
use App\Domain\CompPlan\CompPlanVersion;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Money\Money;
use InvalidArgumentException;

/** Creates and changes plan drafts. Only money-related values and business rules can be edited. */
final class DraftEditor
{
    /** The parts of a plan a draft may change; prices, fees and cycle length stay as they are. */
    public const EDITABLE = ['books.level_cents', 'clothing', 'deflation', 'payouts.hold_days', 'rules'];

    public function __construct(private readonly AuditLogger $audit) {}

    public function create(string $name, User $actor): PlanDraft
    {
        $base = CompPlanVersion::query()->live()->orderByDesc('effective_at')->orderByDesc('id')->firstOrFail();
        $settings = $base->settings;
        $settings['rules'] = $base->toPlan()->rules();

        $draft = PlanDraft::create(['name' => $name, 'base_version' => $base->version, 'settings' => $settings, 'created_by' => $actor->id]);
        $this->audit->record('comp_plan.draft_created', $draft, "Draft \"{$name}\" started from {$base->version}", [], $actor);

        return $draft;
    }

    /**
     * @param  array{books_level_cents: list<int>, clothing_qualifying_min_cents: int, brackets: list<array{rank: int, min_cents: int, max_cents: int|null, level_cents: list<int>}>, deflation_bracket_cents: int, deflation_levels: list<int>, hold_days: int, rules: array<string, mixed>}  $values
     */
    public function update(PlanDraft $draft, array $values, User $actor): PlanDraft
    {
        if ($draft->isPublished()) {
            throw new InvalidArgumentException('This draft is already published. Start a new draft to change the plan again.');
        }

        $s = $draft->settings;
        $s['books']['level_cents'] = array_map('intval', $values['books_level_cents']);
        $s['clothing']['qualifying_min_cents'] = $values['clothing_qualifying_min_cents'];
        $s['clothing']['brackets'] = array_map(fn (array $b): array => [
            'rank' => (int) $b['rank'], 'min_cents' => (int) $b['min_cents'], 'max_cents' => $b['max_cents'] === null ? null : (int) $b['max_cents'],
            'level_cents' => array_map('intval', $b['level_cents']),
        ], $values['brackets']);
        $s['deflation']['bracket_cents'] = $values['deflation_bracket_cents'];
        $s['deflation']['levels'] = array_map('intval', $values['deflation_levels']);
        $s['payouts']['hold_days'] = $values['hold_days'];
        $s['rules'] = array_merge($s['rules'] ?? CompPlan::RULE_DEFAULTS, array_intersect_key($values['rules'], CompPlan::RULE_DEFAULTS));

        CompPlanValidator::assertValid($s); // throws with a readable message

        $changed = $s !== $draft->settings;
        $draft->forceFill(['settings' => $s])->save();

        if ($changed) {
            $this->audit->record('comp_plan.draft_updated', $draft, "Draft \"{$draft->name}\" changed", [], $actor);
        }

        return $draft;
    }

    /**
     * What differs from the plan the draft started from, for the review screen.
     *
     * @return list<array{what: string, from: string, to: string}>
     */
    public function changes(PlanDraft $draft): array
    {
        $base = CompPlanVersion::query()->where('version', $draft->base_version)->first();

        if ($base === null) {
            return [];
        }

        $from = self::flatten(array_merge($base->settings, ['rules' => $base->toPlan()->rules()]));
        $to = self::flatten($draft->settings);
        $out = [];

        foreach ($to as $key => $value) {
            if (($from[$key] ?? null) !== $value) {
                $out[] = ['what' => self::label($key), 'from' => array_key_exists($key, $from) ? self::show($key, $from[$key]) : '—', 'to' => self::show($key, $value)];
            }
        }

        return $out;
    }

    private const LABELS = [
        'books.level_cents' => 'Books, per level',
        'clothing.qualifying_min_cents' => 'Clothing spend to qualify',
        'deflation.bracket_cents' => 'Deflation bracket',
        'deflation.levels' => 'Deflated levels',
        'payouts.hold_days' => 'Hold before release (days)',
        'rules.books_unqualified_upline' => 'Books share of a dormant upline',
        'rules.clothing_unqualified_upline' => 'Clothing share of an unqualified upline',
        'rules.forfeited_downline' => 'Share of a forfeited position',
        'rules.clothing_mid_cycle_method' => 'Mid-cycle clothing upgrades',
        'rules.restart_purchase_pays' => 'Restart purchases pay uplines',
    ];

    private static function label(string $key): string
    {
        if (preg_match('/^clothing\.brackets\.(\d+)\.(level_cents|min_cents|max_cents)$/', $key, $m) === 1) {
            $rank = (int) $m[1] + 1;

            return match ($m[2]) {
                'level_cents' => "Clothing CP{$rank}, per level",
                'min_cents' => "Clothing CP{$rank} starts at",
                default => "Clothing CP{$rank} ends at",
            };
        }

        return self::LABELS[$key] ?? $key;
    }

    private static function show(string $key, mixed $value): string
    {
        $money = fn (mixed $c): string => is_int($c) ? Money::cents($c)->format() : (string) json_encode($c);

        return match (true) {
            str_ends_with($key, '_cents') && is_array($value) => implode(' · ', array_map($money, $value)),
            str_ends_with($key, '_cents') => $money($value),
            is_bool($value) => $value ? 'Yes' : 'No',
            is_array($value) => implode(', ', array_map(fn ($v): string => (string) $v, $value)),
            is_string($value) => str_replace('_', ' ', $value),
            default => (string) json_encode($value),
        };
    }

    /**
     * @param  array<string, mixed>  $a
     * @return array<string, mixed>
     */
    private static function flatten(array $a, string $prefix = ''): array
    {
        $out = [];
        foreach ($a as $k => $v) {
            $key = $prefix === '' ? (string) $k : $prefix.'.'.$k;
            if (is_array($v) && ! array_is_list($v)) {
                $out += self::flatten($v, $key);
            } elseif (is_array($v) && $v !== [] && is_array($v[0])) {
                foreach ($v as $i => $item) {
                    $out += self::flatten((array) $item, $key.'.'.$i);
                }
            } else {
                $out[$key] = $v;
            }
        }

        return $out;
    }
}
