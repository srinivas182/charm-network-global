<?php

declare(strict_types=1);

namespace App\Domain\Enrollment;

use App\Domain\Disclosure\IncomeDisclosures;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Time-stamped record of every agreement a member accepts, with the document
 * version (FTC/IDS evidence, checklist 8.3).
 */
final class AgreementRecorder
{
    /** Required at join. Versions come from config/cng.php. */
    public const REQUIRED_AT_JOIN = ['distributor_agreement', 'cancellation_right', 'income_disclosure', 'age_18'];

    /**
     * @param  array{ip?: string|null, user_agent?: string|null, accepted_at?: \DateTimeInterface|null}  $context
     */
    public function recordJoin(User $user, bool $smsConsent, array $context): void
    {
        $documents = self::REQUIRED_AT_JOIN;

        if ($smsConsent) {
            $documents[] = 'sms_consent';
        }

        $now = $context['accepted_at'] ?? now();

        DB::table('agreement_acceptances')->insert(array_map(fn (string $document): array => [
            'user_id' => $user->id,
            'document' => $document,
            'version' => $document === 'income_disclosure' ? IncomeDisclosures::versionForJoin() : (string) config("cng.agreements.{$document}", 'unversioned'),
            'accepted_at' => $now,
            'ip' => $context['ip'] ?? null,
            'user_agent' => isset($context['user_agent']) ? substr($context['user_agent'], 0, 255) : null,
        ], $documents));
    }
}
