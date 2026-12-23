<?php

declare(strict_types=1);

namespace App\Domain\Shopify;

use App\Domain\Integrations\IntegrationVault;
use App\Domain\Integrations\Provider;
use App\Domain\Members\Member;
use App\Jobs\SyncShopifyCustomer;
use Illuminate\Database\Eloquent\Builder;
use RuntimeException;

/**
 * Sprint 25h · Members as Shopify customers (works on the Grow plan, no Plus needed). Each
 * member is a customer in the store tagged "CNG Member" and with their member ID, so the support
 * team sees who is a member and the member signs in to the store with Shopify's email code.
 * When a membership ends, the tags come off; the customer and their orders stay.
 *
 * Sprint 25d · Each member also gets a personal 20% code ("CNG-<id>"): their wholesale price
 * when they buy, and their customers' discount through their link. It is switched off when the
 * membership ends. There is never a public discount on the store.
 */
final class ShopifyCustomers
{
    public const TAG = 'CNG Member';

    public const DISCOUNT_PERCENT = 20;

    private const MEMBER_STATUSES = [Member::STATUS_PENDING, Member::STATUS_ACTIVE, Member::STATUS_DORMANT];

    public function __construct(private readonly ShopifyClient $shopify, private readonly IntegrationVault $vault) {}

    public function connected(): bool
    {
        return $this->vault->config(Provider::Shopify) !== null;
    }

    /** Queues the members whose store customer is missing, out of date or should lose its tags. Returns how many. */
    public function queueDue(int $limit = 200): int
    {
        if (! $this->connected()) {
            return 0;
        }

        $ids = $this->due()->limit($limit)->pluck('members.id');
        $ids->each(fn ($id) => SyncShopifyCustomer::dispatch((int) $id));

        return $ids->count();
    }

    /** @return Builder<Member> */
    public function due(): Builder
    {
        return Member::query()->join('users', 'users.id', '=', 'members.user_id')->select('members.*')
            ->whereNotNull('members.sponsor_id')
            ->where(fn (Builder $q) => $q
                ->where(fn (Builder $w) => $w->whereIn('members.status', self::MEMBER_STATUSES)->where(fn (Builder $x) => $x
                    ->whereNull('members.shopify_customer_id')->orWhere('members.shopify_tagged', false)->orWhereColumn('members.shopify_email', '!=', 'users.email')
                    ->orWhere('members.shopify_discount_active', false)))
                ->orWhere(fn (Builder $w) => $w->whereNotIn('members.status', self::MEMBER_STATUSES)->where(fn (Builder $x) => $x
                    ->where('members.shopify_tagged', true)->orWhere('members.shopify_discount_active', true))))
            ->orderBy('members.id');
    }

    public function sync(Member $member): void
    {
        $member->loadMissing('user');
        $isMember = in_array($member->status, self::MEMBER_STATUSES, true);
        $parts = preg_split('/\s+/', trim($member->user->name)) ?: [];
        $first = (string) array_shift($parts);
        $last = implode(' ', $parts);

        try {
            $id = $this->shopify->syncCustomer($member->shopify_customer_id, $member->user->email, $first, $last, [self::TAG, 'CNG-'.$member->id], $isMember);
        } catch (RuntimeException $e) {
            $member->forceFill(['shopify_sync_error' => mb_substr($e->getMessage(), 0, 250)])->save();

            throw $e;
        }

        $member->forceFill([
            'shopify_customer_id' => $id, 'shopify_email' => $member->user->email, 'shopify_tagged' => $isMember,
            'shopify_synced_at' => now(), 'shopify_sync_error' => null,
        ])->save();

        // The personal code: a separate step, so a missing write_discounts scope never blocks the customer.
        try {
            $discountId = $this->shopify->syncDiscountCode($member->shopify_discount_id, $member->discountCode(),
                'CNG member '.$member->id.' ('.self::DISCOUNT_PERCENT.'%)', self::DISCOUNT_PERCENT, $isMember);
        } catch (RuntimeException $e) {
            $member->forceFill(['shopify_sync_error' => mb_substr('Discount code: '.$e->getMessage(), 0, 250)])->save();

            throw $e;
        }

        $member->forceFill([
            'shopify_discount_code' => $member->discountCode(),
            'shopify_discount_id' => $discountId === '' ? null : $discountId,
            'shopify_discount_active' => $isMember && $discountId !== '',
        ])->save();
    }
}
