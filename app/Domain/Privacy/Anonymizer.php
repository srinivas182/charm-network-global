<?php

declare(strict_types=1);

namespace App\Domain\Privacy;

use App\Domain\Marketing\Consent;
use App\Domain\Marketing\Consents;
use App\Domain\Marketing\MailchimpClient;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Carries out a deletion request. Personal details are removed or replaced; records the law
 * requires CNG to keep (orders and sales tax, commissions and payouts, tax forms, the audit
 * log and proof of consent) stay, tied to the anonymous member number. The member's place in
 * the genealogy stays as an anonymous position so nobody else's upline changes.
 */
final class Anonymizer
{
    public const KEPT = [
        'Orders and sales-tax records (state and ZIP kept, name and street removed): tax law',
        'Commission, payout, and fee records under the member number: tax and accounting law',
        'Tax forms (W-9 / W-8BEN): IRS record-keeping rules',
        'Proof of marketing consent and the audit log: to show the law was followed',
    ];

    public function __construct(private readonly Consents $consents, private readonly MailchimpClient $mailchimp) {}

    /**
     * Things staff should resolve or accept before deleting.
     *
     * @return list<array{hard: bool, text: string}>
     */
    public function blockers(User $user): array
    {
        $memberId = DB::table('members')->where('user_id', $user->id)->value('id');
        $out = [];

        if ($user->staff_role_id !== null) {
            $out[] = ['hard' => true, 'text' => 'This is a staff account. Remove the staff role first.'];
        }

        if ($memberId !== null) {
            if (DB::table('payouts')->where('member_id', $memberId)->whereIn('status', ['pending', 'sent'])->exists()) {
                $out[] = ['hard' => true, 'text' => 'A payout is still on its way. Wait until it is paid or fails.'];
            }

            $balance = (int) DB::table('commission_entries')->where('member_id', $memberId)->sum('net_cents');

            if ($balance > 0) {
                $out[] = ['hard' => false, 'text' => 'The member is still owed $'.intdiv($balance, 100).'.'.str_pad((string) ($balance % 100), 2, '0', STR_PAD_LEFT).' in commissions. Pay it first, or note in the response that they chose to give it up.'];
            }

            if (DB::table('members')->where('sponsor_id', $memberId)->exists()) {
                $out[] = ['hard' => false, 'text' => 'The member sponsors others. Their position stays in the tree as an anonymous member, so no upline changes.'];
            }
        }

        return $out;
    }

    public function anonymize(User $user): void
    {
        $email = $user->email;
        $memberId = DB::table('members')->where('user_id', $user->id)->value('id');

        // Stop marketing on every channel first, so the consent record shows it.
        foreach (Consent::CHANNELS as $channel) {
            if ($this->consents->allows($user, $channel)) {
                $this->consents->set($user, $channel, false, 'privacy');
            }
        }

        DB::transaction(function () use ($user, $memberId): void {
            $label = 'Deleted member'.($memberId !== null ? ' #'.$memberId : '');
            $user->forceFill([
                'name' => $label,
                'email' => 'deleted-'.$user->id.'@deleted.invalid',
                'phone_e164' => null,
                'phone_verified_at' => null,
                'password' => Hash::make(Str::random(64)),
                'two_factor_recovery_codes' => null,
                'remember_token' => null,
                'disabled_at' => now(),
                'anonymized_at' => now(),
            ])->save();

            DB::table('known_devices')->where('user_id', $user->id)->delete();
            DB::table('user_sessions')->where('user_id', $user->id)->delete();
            DB::table('support_tickets')->where('user_id', $user->id)->update(['subject' => 'Removed at the member\'s request', 'body' => 'Removed at the member\'s request.']);
            DB::table('enrollment_drafts')->where('email', $user->getOriginal('email'))->delete();

            if ($memberId === null) {
                return;
            }

            DB::table('members')->where('id', $memberId)->update(['username' => null, 'status' => 'cancelled', 'updated_at' => now()]);
            DB::table('subscriptions')->where('member_id', $memberId)->update(['status' => 'cancelled', 'cancelled_at' => now(), 'ship_to' => json_encode(['removed' => true])]);
            DB::table('payment_methods')->where('member_id', $memberId)->delete();
            DB::table('payout_accounts')->where('member_id', $memberId)->update(['account_ref' => 'removed']);
            DB::table('retail_sales')->where('member_id', $memberId)->update(['customer_name' => 'Removed', 'customer_email' => null, 'confirmation' => null, 'certified_ip' => null]);

            DB::table('orders')->where('member_id', $memberId)->whereNotNull('ship_to')->orderBy('id')->each(function ($order): void {
                $to = json_decode((string) $order->ship_to, true) ?: [];
                $kept = array_intersect_key($to, array_flip(['city', 'region', 'postal_code', 'country']));
                DB::table('orders')->where('id', $order->id)->update(['ship_to' => json_encode($kept + ['name' => 'Removed']), 'email' => null]);
            });

            foreach (DB::table('kyc_checks')->where('member_id', $memberId)->get(['id', 'front_path', 'back_path']) as $check) {
                foreach ([$check->front_path, $check->back_path] as $path) {
                    if ($path !== null && $path !== 'removed') {
                        Storage::disk('local')->delete($path);
                    }
                }
                DB::table('kyc_checks')->where('id', $check->id)->update(['front_path' => 'removed', 'back_path' => null]);
            }
        });

        try {
            $this->mailchimp->forget($email);
        } catch (Throwable $e) {
            report($e); // the contact is already unsubscribed; staff can remove it in Mailchimp
        }
    }
}
