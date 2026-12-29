<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\CompPlan\CompPlan;
use App\Domain\CompPlan\CompPlanRepository;
use App\Domain\CompPlan\CompPlanVersion;
use App\Domain\CompPlan\PlanRulesAmender;
use App\Domain\Settings\TimeZoneSetting;
use App\Http\Auth\StepUpCode;
use App\Models\User;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/**
 * A10 · Comp plan settings: the versioned plan, its business rules (forfeited downline,
 * unqualified uplines, auto-ship retries …) and the platform time zone.
 */
final class CompPlanController
{
    public function show(CompPlanRepository $plans, TimeZoneSetting $timezone): Response
    {
        return Inertia::render('admin/comp-plan', [
            'screen' => ['route' => 'comp-plan', 'code' => 'A10', 'title' => 'Comp plan settings', 'purpose' => 'The versioned compensation plan, its business rules, and the platform time zone.', 'week' => 2],
            'versions' => CompPlanVersion::query()->orderByDesc('effective_at')->orderByDesc('id')
                ->get(['id', 'version', 'status', 'effective_at', 'activated_at', 'notes', 'settings']),
            'rules' => $plans->current()->rules(),
            'timezone' => $timezone->describe(),
            'timezones' => array_values(array_filter(DateTimeZone::listIdentifiers(), fn (string $z): bool => str_starts_with($z, 'America/') || str_starts_with($z, 'Europe/') || str_starts_with($z, 'Asia/') || $z === 'UTC')),
            'canChange' => Gate::allows('comp_plan.change'),
        ]);
    }

    public function updateRules(Request $request, PlanRulesAmender $amender, StepUpCode $stepUp): RedirectResponse
    {
        $data = $request->validate([
            'forfeited_downline' => ['required', Rule::in(CompPlan::RECIPIENTS)],
            'books_unqualified_upline' => ['required', Rule::in(['roll_up', 'company'])],
            'clothing_unqualified_upline' => ['required', Rule::in(['roll_up', 'company'])],
            'clothing_mid_cycle_method' => ['required', Rule::in(CompPlan::MID_CYCLE_METHODS)],
            'restart_purchase_pays' => ['required', 'boolean'],
            'payout_minimum_cents' => ['required', 'integer', 'min:1', 'max:100000'],
            'kyc_required_for_payout' => ['required', 'boolean'],
            'autoship_retry_days' => ['required', 'array', 'min:1', 'max:4'],
            'autoship_retry_days.*' => ['integer', 'min:1', 'max:20'],
            'autoship_reminder_days' => ['required', 'integer', 'min:1', 'max:14'],
            'restart_reminder_days' => ['required', 'array', 'min:1', 'max:6'],
            'restart_reminder_days.*' => ['integer', 'min:1', 'max:30'],
            'shopify_manual_assign_days' => ['required', 'integer', 'min:1', 'max:60'],
            // Sprint 25b/25d
            'clothing_requires_autoship' => ['required', 'boolean'],
            'retail_bonus_bps' => ['required', 'integer', 'min:0', 'max:3000'],
            'monthly_fee_cents' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'retail_bonus_first_month_cutoff_day' => ['required', 'integer', 'min:1', 'max:28'],
            'retail_orders_pay_upline' => ['required', 'boolean'],
            'effective_at' => ['nullable', 'date'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'code' => ['required', 'string', 'max:12'],
        ]);
        $user = $this->user($request);
        $stepUp->verify($user, $data['code']);

        $effective = isset($data['effective_at']) ? CarbonImmutable::parse((string) $data['effective_at']) : now()->toImmutable()->addMinute();
        $rules = collect($data)->only(array_keys(CompPlan::RULE_DEFAULTS))->all();
        $rules['autoship_retry_days'] = array_values(array_unique(array_map('intval', $rules['autoship_retry_days'])));
        sort($rules['autoship_retry_days']);
        $rules['restart_reminder_days'] = array_values(array_unique(array_map('intval', $rules['restart_reminder_days'])));
        rsort($rules['restart_reminder_days']);
        $rules['autoship_reminder_days'] = (int) $rules['autoship_reminder_days'];
        $rules['shopify_manual_assign_days'] = (int) $rules['shopify_manual_assign_days'];
        $rules['restart_purchase_pays'] = (bool) $rules['restart_purchase_pays'];
        $rules['kyc_required_for_payout'] = (bool) $rules['kyc_required_for_payout'];
        $rules['payout_minimum_cents'] = (int) $rules['payout_minimum_cents'];
        $rules['clothing_requires_autoship'] = (bool) $rules['clothing_requires_autoship'];
        $rules['retail_bonus_bps'] = (int) $rules['retail_bonus_bps'];
        $rules['monthly_fee_cents'] = (int) ($rules['monthly_fee_cents'] ?? app(CompPlanRepository::class)->current()->rule('monthly_fee_cents'));
        $rules['retail_bonus_first_month_cutoff_day'] = (int) $rules['retail_bonus_first_month_cutoff_day'];
        $rules['retail_orders_pay_upline'] = (bool) $rules['retail_orders_pay_upline'];

        try {
            $version = $amender->amend($rules, $effective, (string) $data['reason'], $user);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['rules' => $e->getMessage()]);
        }

        return back()->with('status', "Plan {$version->version} saved; the new rules apply from ".$version->effective_at?->toDayDateTimeString().'.');
    }

    public function updateTimezone(Request $request, TimeZoneSetting $timezone, StepUpCode $stepUp): RedirectResponse
    {
        $data = $request->validate([
            'zone' => ['required', 'string', 'max:64'],
            'from' => ['nullable', 'date'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'code' => ['required', 'string', 'max:12'],
        ]);
        $user = $this->user($request);
        $stepUp->verify($user, $data['code']);

        try {
            $timezone->change((string) $data['zone'], isset($data['from']) ? (string) $data['from'] : null, (string) $data['reason'], $user);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['zone' => $e->getMessage()]);
        }

        return back()->with('status', 'Time zone saved.');
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
