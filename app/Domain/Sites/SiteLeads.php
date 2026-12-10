<?php

declare(strict_types=1);

namespace App\Domain\Sites;

use App\Domain\Members\Member;
use App\Notifications\SiteLeadAutoReply;
use App\Notifications\SiteLeadReceived;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use InvalidArgumentException;

/** Questions visitors leave on a member's website: stored, the member alerted, the visitor thanked. */
final class SiteLeads
{
    /** @param  array{name: string, email?: string|null, phone?: string|null, message: string, consent_email?: bool, consent_sms?: bool}  $data */
    public function capture(Member $member, array $data, ?string $ip, string $language): int
    {
        $email = trim((string) ($data['email'] ?? '')) ?: null;
        $phone = preg_replace('/[^\d+]/', '', (string) ($data['phone'] ?? '')) ?: null;
        if ($email === null && $phone === null) {
            throw new InvalidArgumentException('Leave an email address or a phone number so I can reply.');
        }

        $id = (int) DB::table('site_leads')->insertGetId([
            'member_id' => $member->id, 'name' => mb_substr(trim($data['name']), 0, 80), 'email' => $email, 'phone' => $phone !== null ? mb_substr($phone, 0, 20) : null,
            'message' => mb_substr(trim($data['message']), 0, 1000), 'consent_email' => (bool) ($data['consent_email'] ?? false),
            'consent_sms' => (bool) ($data['consent_sms'] ?? false), 'ip' => $ip, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $member->loadMissing('user');
        $member->user->notify(new SiteLeadReceived(mb_substr(trim($data['name']), 0, 80)));
        if ($email !== null) {
            Notification::route('mail', $email)->notify(new SiteLeadAutoReply(explode(' ', $member->user->name)[0], $language));
        }

        return $id;
    }

    public function setStatus(Member $member, int $leadId, string $status): void
    {
        if (! in_array($status, ['new', 'contacted', 'closed'], true)) {
            throw new InvalidArgumentException('Unknown status.');
        }
        DB::table('site_leads')->where('member_id', $member->id)->where('id', $leadId)->update(['status' => $status, 'updated_at' => now()]);
    }
}
