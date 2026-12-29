<?php

declare(strict_types=1);

namespace App\Domain\Payouts;

use App\Domain\Compliance\TaxForm;
use App\Domain\Integrations\IntegrationConfig;
use App\Domain\Integrations\IntegrationVault;
use App\Domain\Integrations\Provider;
use App\Domain\Integrations\TestResult;
use App\Domain\Payouts\Paymenture\PaymentureClient;
use App\Domain\Payouts\Paymenture\PaymentureRejected;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use RuntimeException;
use Throwable;

/**
 * Paymenture payouts (Sprint 24e, from Paymenture's API documentation).
 *
 * Each member gets a Paymenture user once: found by our id (externalUserId "CNG-<member id>"),
 * else linked by email if they already have a Paymenture account, else created. The id is kept on
 * their payout account. Each approved payout is one POST /payout to their Paymenture e-wallet,
 * funded from CNG's Tenant Distribution Wallet and deduplicated by "cng-payout-<payout id>".
 * Completion comes by webhook (checked back with Paymenture before it is trusted) and an hourly
 * status check (cng:payouts-sync).
 */
final class PaymentureProvider extends PendingApiProvider
{
    /** Paymenture payout statuses → ours. */
    public const STATUS = [
        'success' => 'paid', 'completed' => 'paid', 'complete' => 'paid', 'paid' => 'paid',
        'pending' => 'sent', 'processing' => 'sent',
        'failed' => 'failed', 'cancelled' => 'failed', 'canceled' => 'failed', 'rejected' => 'failed', 'declined' => 'failed', 'reversed' => 'failed',
    ];

    public function __construct(IntegrationVault $vault, private readonly PaymentureClient $client)
    {
        parent::__construct($vault);
    }

    protected function provider(): Provider
    {
        return Provider::Paymenture;
    }

    public static function externalUserId(int $memberId): string
    {
        return 'CNG-'.$memberId;
    }

    public static function externalTransactionId(int $payoutId): string
    {
        return 'cng-payout-'.$payoutId;
    }

    public function isReady(): bool
    {
        $config = $this->vault->config(Provider::Paymenture);

        return $config !== null && $config->get('api_key', $config->get('client_id')) !== '' && $config->get('api_secret', $config->get('client_secret')) !== '';
    }

    public function send(Payout $payout, PayoutAccount $account): PayoutResult
    {
        $config = $this->config();
        $reference = self::externalTransactionId($payout->id);

        try {
            $userId = $this->ensureUser($account);
        } catch (Throwable $e) {
            return new PayoutResult('failed', null, 'The member\'s Paymenture account could not be set up: '.$e->getMessage());
        }

        try {
            $created = $this->client->createPayout($config, $userId, $this->email($account), $payout->amount_cents, $reference, route('webhooks.payouts', ['provider' => 'paymenture']));
        } catch (PaymentureRejected $e) {
            if ($e->isDuplicate() || ($e->isFinal() && $payout->attempts > 1)) {
                // An earlier attempt reached Paymenture (or may have). Never return the money to the wallet on a
                // guess: leave it "sent"; the webhook settles it by our reference, or finance checks in Paymenture.
                return new PayoutResult('sent', null, 'Check in Paymenture (payout '.$reference.'): '.$e->getMessage());
            }

            if ($e->isFinal()) {
                return new PayoutResult('failed', null, 'Paymenture refused the payout: '.$e->getMessage());
            }

            throw $e; // their side: the job retries; the reference stops a double payment
        }

        $status = $created['status'];

        if ($status === 'pending') {
            try {
                $status = $this->client->confirmPayout($config, $created['transactionId'], $reference);
            } catch (Throwable $e) {
                report($e);

                return new PayoutResult('sent', $created['transactionId'], 'Check in Paymenture: the payout is pending and could not be confirmed ('.$e->getMessage().').');
            }
        }

        return new PayoutResult(self::STATUS[$status] ?? 'sent', $created['transactionId'], 'Paymenture '.($status !== '' ? $status : 'accepted'));
    }

    /** The latest status of a payout already sent, read from Paymenture (never from a webhook body). */
    public function status(string $transactionId, ?int $expectedPayoutId = null): PayoutResult
    {
        $payout = $this->client->payout($this->config(), $transactionId);
        $raw = strtolower((string) ($payout['status'] ?? ''));

        if ($expectedPayoutId !== null && ($payout['externalTransactionId'] ?? null) !== self::externalTransactionId($expectedPayoutId)) {
            throw new RuntimeException('Paymenture payout '.$transactionId.' does not belong to CNG payout '.$expectedPayoutId.'.');
        }

        return new PayoutResult(self::STATUS[$raw] ?? 'sent', $transactionId, 'Paymenture '.$raw);
    }

    /** Finds, links or creates the member's Paymenture user, and remembers its id. */
    public function ensureUser(PayoutAccount $account): string
    {
        if ($account->provider_token !== null) {
            return $account->provider_token;
        }

        $config = $this->config();
        $member = $account->member()->with('user')->firstOrFail();
        $external = self::externalUserId($member->id);
        $email = $this->email($account);

        try {
            $id = $this->client->findUserId($config, $external);

            if ($id === null && $this->client->emailExists($config, $email)) {
                $id = $this->client->linkUser($config, $email, $external);
            }

            if ($id === null) {
                $form = TaxForm::query()->where(['member_id' => $member->id, 'status' => TaxForm::APPROVED])->latest('id')->first();
                [$first, $last] = array_pad(explode(' ', trim($form->legal_name ?? $member->user->name), 2), 2, '');
                $address = $form !== null ? $form->address : [];

                $id = $this->client->createUser($config, array_filter([
                    'email' => $email,
                    'externalUserId' => $external,
                    'firstName' => mb_substr($first, 0, 100),
                    'lastName' => mb_substr($last !== '' ? $last : $first, 0, 100),
                    'createdBy' => 'cng-platform',
                    'phoneNumber' => preg_match('/^\+[1-9]\d{8,14}$/', (string) $member->user->phone_e164) === 1 ? $member->user->phone_e164 : null,
                    'customerAddress' => array_filter([
                        'addressLine1' => isset($address['line1']) ? mb_substr((string) $address['line1'], 0, 100) : null,
                        'city' => isset($address['city']) ? mb_substr((string) $address['city'], 0, 100) : null,
                        'subdivision' => isset($address['region']) ? mb_substr((string) $address['region'], 0, 100) : null,
                        'postalCode' => isset($address['postal_code']) ? mb_substr((string) $address['postal_code'], 0, 10) : null,
                        'country' => $form?->country,
                    ], fn ($v): bool => $v !== null && $v !== ''),
                    'sendWelcomeEmail' => true,
                ], fn ($v): bool => $v !== null && $v !== '' && $v !== []));
            }
        } catch (RuntimeException $e) {
            $account->forceFill(['provider_error' => mb_substr($e->getMessage(), 0, 255)])->save();

            throw $e;
        }

        $account->forceFill(['provider_token' => $id, 'provider_error' => null])->save();

        return $id;
    }

    /** Sprint 29c · Starts hosted identity verification for the member; returns Paymenture's address. */
    public function startKyc(PayoutAccount $account): string
    {
        return $this->client->kycSession($this->config(), $this->ensureUser($account));
    }

    /** Sprint 29c · The member's identity check status at Paymenture. */
    public function kycStatus(PayoutAccount $account): string
    {
        return $this->client->kycStatus($this->config(), $this->ensureUser($account));
    }

    /**
     * Sprint 29c · Payouts Paymenture recorded for the tenant between two dates (at most 30 days).
     *
     * @return list<array<string, mixed>>
     */
    public function tenantPayouts(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return $this->client->tenantPayouts($this->config(), $from, $to);
    }

    /** One-time sign-in to the member's Paymenture wallet, when CNG has SSO switched on with Paymenture. */
    public function walletLoginUrl(PayoutAccount $account): ?string
    {
        $config = $this->vault->config(Provider::Paymenture);

        if ($config === null || $config->get('sso_enabled', 'no') !== 'yes' || ! $this->isReady()) {
            return null;
        }

        return $this->client->loginUrl($config, $this->ensureUser($account), self::externalUserId($account->member_id));
    }

    public function test(IntegrationConfig $config): TestResult
    {
        if (! str_starts_with($config->get('api_base_url', 'https://'), 'https://')) {
            return TestResult::failed('The API address must start with https://.');
        }

        if ($config->get('api_key', $config->get('client_id')) === '' || $config->get('api_secret', $config->get('client_secret')) === '') {
            return TestResult::failed('Enter the API key and API secret Paymenture sent you.');
        }

        try {
            $tenant = $this->client->verify($config);
        } catch (ConnectionException) {
            return TestResult::failed('Could not reach Paymenture. Check the API address.');
        } catch (PaymentureRejected $e) {
            return TestResult::failed('Paymenture refused the keys ('.$e->getMessage().'). Check the API key and secret, that they are for this '.($config->isLive() ? 'live' : 'sandbox').' address, and that the server clock is right.');
        }

        return TestResult::ok('Connected to Paymenture as "'.$tenant['tenantName'].'". Approved payout batches will be paid into members\' Paymenture e-wallets from CNG\'s distribution wallet.');
    }

    private function email(PayoutAccount $account): string
    {
        if (str_contains($account->account_ref, '@')) {
            return mb_strtolower(trim($account->account_ref));
        }

        return mb_strtolower($account->member()->with('user')->firstOrFail()->user->email);
    }

    private function config(): IntegrationConfig
    {
        return $this->vault->config(Provider::Paymenture) ?? throw new RuntimeException('Paymenture is not set up.');
    }
}
