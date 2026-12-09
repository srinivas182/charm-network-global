<?php

namespace Database\Seeders;

use App\Domain\CompPlan\CompPlanVersion;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * Seeds compensation plan v30 as the live plan. Safe to run more than once.
 */
class CompPlanSeeder extends Seeder
{
    public function run(): void
    {
        if (CompPlanVersion::query()->where('version', 'v30')->exists()) {
            return;
        }

        $effective = CarbonImmutable::parse('2026-01-01 00:00:00', (string) config('cng.timezone'));

        CompPlanVersion::create([
            'version' => 'v30',
            'status' => CompPlanVersion::STATUS_LIVE,
            'effective_at' => $effective,
            'activated_at' => $effective,
            'settings' => require database_path('data/comp_plan_v30.php'),
            'notes' => 'Seeded from CNG Software Functional Verification Checklist v30.',
        ]);
    }
}
