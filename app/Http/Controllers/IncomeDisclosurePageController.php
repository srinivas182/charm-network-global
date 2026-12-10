<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Disclosure\IncomeDisclosure;
use Barryvdh\DomPDF\Facade\Pdf;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response;

/** Public Income Disclosure Statement: the current one, any earlier published version, and a PDF. */
final class IncomeDisclosurePageController
{
    public function show(?string $version = null): InertiaResponse
    {
        $d = $this->find($version);

        return Inertia::render('income-disclosure', [
            'statement' => $d === null ? null : self::props($d),
            'isCurrent' => $d !== null && $d->is(IncomeDisclosure::current()),
            'earlier' => IncomeDisclosure::query()->whereIn('status', [IncomeDisclosure::PUBLISHED, IncomeDisclosure::SUPERSEDED])
                ->latest('published_at')->get(['version', 'label'])->map(fn (IncomeDisclosure $e): array => ['version' => (string) $e->version, 'label' => $e->label])->all(),
        ]);
    }

    public function pdf(string $version): Response
    {
        $d = $this->find($version);
        abort_if($d === null, 404);

        return Pdf::loadView('pdf.income-disclosure', ['s' => self::props($d)])
            ->setPaper('letter')
            ->setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'DejaVu Sans'])
            ->download("cng-income-disclosure-{$version}.pdf");
    }

    private function find(?string $version): ?IncomeDisclosure
    {
        if ($version === null) {
            return IncomeDisclosure::current();
        }

        return IncomeDisclosure::query()->where('version', $version)->whereIn('status', [IncomeDisclosure::PUBLISHED, IncomeDisclosure::SUPERSEDED])->first();
    }

    /** @return array<string, mixed> */
    private static function props(IncomeDisclosure $d): array
    {
        return ['version' => (string) $d->version, 'label' => $d->label, 'start' => $d->period_start->toDateString(), 'end' => $d->period_end->toDateString(),
            'publishedAt' => $d->published_at?->toIso8601String(), 'text' => $d->statement_text, 'figures' => $d->figures];
    }
}
