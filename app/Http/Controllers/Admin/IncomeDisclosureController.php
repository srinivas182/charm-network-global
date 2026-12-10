<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Disclosure\IncomeDisclosure;
use App\Domain\Disclosure\IncomeDisclosures;
use App\Models\User;
use App\Support\Clock\PlatformClock;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** A18 · Income Disclosure Statement: build from the ledger, check, then publish. */
final class IncomeDisclosureController
{
    public function __construct(private readonly IncomeDisclosures $disclosures) {}

    public function index(PlatformClock $clock): Response
    {
        $lastYear = (int) $clock->today()->format('Y') - 1;

        return Inertia::render('admin/income-disclosures', [
            'disclosures' => IncomeDisclosure::query()->latest('id')->get()->map(fn (IncomeDisclosure $d): array => self::row($d))->all(),
            'current' => IncomeDisclosure::current()?->version,
            'defaults' => ['label' => (string) $lastYear, 'start' => "{$lastYear}-01-01", 'end' => "{$lastYear}-12-31"],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'label' => ['required', 'string', 'max:40'],
            'start' => ['required', 'date_format:Y-m-d'],
            'end' => ['required', 'date_format:Y-m-d', 'after:start'],
            'include_purchases' => ['required', 'boolean'],
        ]);
        $d = $this->disclosures->create((string) $data['label'], (string) $data['start'], (string) $data['end'], (bool) $data['include_purchases'], $this->user($request));

        return redirect()->route('admin.income-disclosure.show', $d)->with('status', 'Draft built from the commission ledger. Check it, add counsel\'s wording, then publish.');
    }

    public function show(IncomeDisclosure $disclosure): Response
    {
        $disclosure->load('publisher:id,name');

        return Inertia::render('admin/income-disclosure', [
            'disclosure' => self::row($disclosure) + ['figures' => $disclosure->figures, 'text' => $disclosure->statement_text,
                'needsCounsel' => str_contains($disclosure->statement_text, IncomeDisclosure::COUNSEL_MARKER),
                'publishedBy' => $disclosure->publisher?->name],
        ]);
    }

    public function update(Request $request, IncomeDisclosure $disclosure): RedirectResponse
    {
        $data = $request->validate(['text' => ['required', 'string', 'min:40', 'max:10000'], 'reason' => ['required', 'string', 'min:5', 'max:500']]);

        return $this->attempt(fn () => $this->disclosures->updateText($disclosure, (string) $data['text'], (string) $data['reason'], $this->user($request)), 'Text saved.', 'text');
    }

    public function rebuild(Request $request, IncomeDisclosure $disclosure): RedirectResponse
    {
        return $this->attempt(fn () => $this->disclosures->rebuild($disclosure, $this->user($request)), 'Figures rebuilt from the commission ledger.', 'publish');
    }

    public function publish(Request $request, IncomeDisclosure $disclosure): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);

        return $this->attempt(fn () => $this->disclosures->publish($disclosure, (string) $data['reason'], $this->user($request)),
            'Published. New members now read and confirm this statement when they join.', 'publish');
    }

    public function destroy(Request $request, IncomeDisclosure $disclosure): RedirectResponse
    {
        try {
            $this->disclosures->delete($disclosure, $this->user($request));
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['publish' => $e->getMessage()]);
        }

        return redirect()->route('admin.income-disclosure')->with('status', 'Draft deleted.');
    }

    /** @return array<string, mixed> */
    private static function row(IncomeDisclosure $d): array
    {
        $figures = $d->figures;

        return ['id' => $d->id, 'label' => $d->label, 'start' => $d->period_start->toDateString(), 'end' => $d->period_end->toDateString(),
            'status' => $d->status, 'version' => $d->version, 'population' => (int) ($figures['population'] ?? 0),
            'includePurchases' => $d->include_purchases, 'builtAt' => $d->built_at->toIso8601String(), 'publishedAt' => $d->published_at?->toIso8601String()];
    }

    private function attempt(callable $action, string $message, string $field): RedirectResponse
    {
        try {
            $action();
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages([$field => $e->getMessage()]);
        }

        return back()->with('status', $message);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
