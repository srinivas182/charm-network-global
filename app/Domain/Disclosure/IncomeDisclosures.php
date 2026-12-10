<?php

declare(strict_types=1);

namespace App\Domain\Disclosure;

use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Clock\PlatformClock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Builds, edits and publishes Income Disclosure Statements. Every step is audited. */
final class IncomeDisclosures
{
    public function __construct(
        private readonly DisclosureBuilder $builder,
        private readonly AuditLogger $audit,
        private readonly PlatformClock $clock,
    ) {}

    public function create(string $label, string $start, string $end, bool $includePurchases, User $actor): IncomeDisclosure
    {
        $disclosure = IncomeDisclosure::create([
            'label' => mb_substr(trim($label), 0, 40), 'period_start' => $start, 'period_end' => $end, 'status' => IncomeDisclosure::DRAFT,
            'figures' => $this->builder->build($start, $end, $includePurchases), 'statement_text' => IncomeDisclosure::defaultText(),
            'include_purchases' => $includePurchases, 'built_by' => $actor->id, 'built_at' => now(),
        ]);
        $this->audit->record('income_disclosure.built', $disclosure, 'Draft built from the commission ledger', ['period' => "{$start} to {$end}"], $actor);

        return $disclosure;
    }

    public function rebuild(IncomeDisclosure $d, User $actor): void
    {
        $this->assertDraft($d);
        $d->forceFill(['figures' => $this->builder->build($d->period_start->toDateString(), $d->period_end->toDateString(), $d->include_purchases),
            'built_by' => $actor->id, 'built_at' => now()])->save();
        $this->audit->record('income_disclosure.rebuilt', $d, 'Figures rebuilt from the commission ledger', [], $actor);
    }

    public function updateText(IncomeDisclosure $d, string $text, string $reason, User $actor): void
    {
        $this->assertDraft($d);
        $d->forceFill(['statement_text' => trim($text)])->save();
        $this->audit->record('income_disclosure.text_changed', $d, $reason, [], $actor);
    }

    public function publish(IncomeDisclosure $d, string $reason, User $actor): void
    {
        $this->assertDraft($d);

        if (str_contains($d->statement_text, IncomeDisclosure::COUNSEL_MARKER)) {
            throw new InvalidArgumentException('Replace the "TO BE CONFIRMED by counsel" text with the wording counsel approved before publishing.');
        }
        if ($d->period_end->toDateString() >= $this->clock->today()->toDateString()) {
            throw new InvalidArgumentException('The period has not ended yet. Publish once it is over.');
        }
        if ($d->built_at < CarbonImmutable::now()->subDay()) {
            throw new InvalidArgumentException('The figures are more than a day old. Rebuild them, check them, then publish.');
        }

        DB::transaction(function () use ($d, $reason, $actor): void {
            $n = IncomeDisclosure::query()->where('label', $d->label)->whereNotNull('version')->count() + 1;
            $version = 'IDS-'.trim((string) preg_replace('/[^A-Za-z0-9]+/', '-', $d->label), '-').'-v'.$n;

            IncomeDisclosure::query()->where('status', IncomeDisclosure::PUBLISHED)->update(['status' => IncomeDisclosure::SUPERSEDED]);
            $d->forceFill(['status' => IncomeDisclosure::PUBLISHED, 'version' => $version, 'published_by' => $actor->id, 'published_at' => now()])->save();
            $this->audit->record('income_disclosure.published', $d, $reason, ['version' => $version, 'population' => $d->figures['population'] ?? null], $actor);
        });
    }

    public function delete(IncomeDisclosure $d, User $actor): void
    {
        $this->assertDraft($d);
        $this->audit->record('income_disclosure.draft_deleted', $d, 'Draft deleted', ['label' => $d->label], $actor);
        $d->delete();
    }

    /** The version recorded when a new member confirms they have read the statement. */
    public static function versionForJoin(): string
    {
        return IncomeDisclosure::current()->version ?? (string) config('cng.agreements.income_disclosure', 'unversioned');
    }

    private function assertDraft(IncomeDisclosure $d): void
    {
        if (! $d->isDraft()) {
            throw new InvalidArgumentException('A published statement cannot be changed. Build a new draft instead.');
        }
    }
}
