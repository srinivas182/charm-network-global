<?php

declare(strict_types=1);

namespace App\Domain\Privacy;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Everything the platform holds about one person, in plain JSON. Secrets are never included:
 * no password or recovery-code hashes, no full tax number, no card or bank numbers, no ID images.
 */
final class DataExporter
{
    /** @return array<string, mixed> */
    public function export(User $user): array
    {
        $memberId = DB::table('members')->where('user_id', $user->id)->value('id');
        $byMember = fn (string $table, array $columns, string $key = 'member_id') => $memberId === null ? [] : DB::table($table)->where($key, $memberId)->orderBy('id')->get($columns)->all();

        return [
            'about' => 'Your personal data held by Charm Network Global, exported '.now()->toIso8601String().'. Card numbers, tax numbers, and ID images are not included for your security; you can ask support for anything else.',
            'account' => [
                'name' => $user->name,
                'email' => $user->email,
                'mobile' => $user->phone_e164,
                'email_verified_at' => $user->email_verified_at?->toIso8601String(),
                'last_login_at' => $user->last_login_at?->toIso8601String(),
                'created_at' => $user->created_at?->toIso8601String(),
            ],
            'membership' => $memberId === null ? null : DB::table('members')->where('id', $memberId)->first(['id', 'username', 'sponsor_id', 'status', 'annual_plan', 'joined_at', 'activated_at']),
            'agreements' => DB::table('agreement_acceptances')->where('user_id', $user->id)->get(['document', 'version', 'accepted_at', 'ip'])->all(),
            'marketing_consents' => DB::table('consents')->where('user_id', $user->id)->orderBy('id')->get(['channel', 'granted', 'wording', 'source', 'ip', 'created_at'])->all(),
            'devices' => DB::table('known_devices')->where('user_id', $user->id)->get(['ip', 'user_agent', 'last_seen_at', 'created_at'])->all(),
            'sessions' => DB::table('user_sessions')->where('user_id', $user->id)->get(['ip', 'user_agent', 'last_seen_at', 'revoked_at', 'created_at'])->all(),
            'books_orders' => $byMember('orders', ['reference', 'source', 'status', 'subtotal_cents', 'shipping_cents', 'tax_cents', 'total_cents', 'ship_to', 'paid_at', 'refunded_at', 'created_at']),
            'auto_ship' => $byMember('subscriptions', ['status', 'next_charge_on', 'ship_to', 'cancelled_at', 'created_at']),
            'saved_cards' => $byMember('payment_methods', ['brand', 'last4', 'expiry', 'created_at']),
            'annual_fee_schedule' => $byMember('fee_schedules', ['kind', 'sequence', 'due_on', 'amount_cents', 'status', 'paid_via', 'paid_at']),
            'clothing_orders' => $byMember('shopify_orders', ['name', 'status', 'volume_cents', 'ordered_at'], 'buyer_member_id'),
            'commissions' => $byMember('commission_entries', ['kind', 'level', 'source_ref', 'rule_detail', 'gross_cents', 'net_cents', 'plan_version', 'earned_at', 'release_at']),
            'payout_accounts' => array_map(fn ($a) => ['provider' => $a->provider, 'account' => mb_substr((string) $a->account_ref, 0, 2).'•••', 'confirmed_at' => $a->confirmed_at, 'replaced_at' => $a->replaced_at], $byMember('payout_accounts', ['provider', 'account_ref', 'confirmed_at', 'replaced_at'])),
            'payouts' => $byMember('payouts', ['amount_cents', 'status', 'failure', 'created_at']),
            'tax_forms' => $byMember('tax_forms', ['form', 'status', 'legal_name', 'business_name', 'tax_classification', 'tin_type', 'tin_last4', 'country', 'address', 'signed_name', 'signed_at']),
            'id_checks' => $byMember('kyc_checks', ['document_type', 'status', 'review_note', 'created_at']),
            'retail_sales' => $byMember('retail_sales', ['sold_on', 'customer_name', 'customer_email', 'items', 'product', 'quantity', 'amount_cents', 'payment_method', 'confirmation', 'certified_at', 'receipt_status']),
            'retail_attestations' => $byMember('compliance_attestations', ['month', 'statement', 'attested_at']),
            'help_assistant' => $memberId === null ? [] : DB::table('help_messages')->join('help_conversations', 'help_conversations.id', '=', 'help_messages.help_conversation_id')
                ->where('help_conversations.member_id', $memberId)->orderBy('help_messages.id')->get(['help_messages.role', 'help_messages.body', 'help_messages.created_at'])->all(),
            'support_tickets' => DB::table('support_tickets')->where('user_id', $user->id)->get(['category', 'subject', 'body', 'order_reference', 'status', 'created_at'])->all(),
            'privacy_requests' => DB::table('privacy_requests')->where('user_id', $user->id)->get(['reference', 'type', 'status', 'due_on', 'completed_at', 'created_at'])->all(),
        ];
    }
}
