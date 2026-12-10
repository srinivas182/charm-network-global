<?php

declare(strict_types=1);

namespace App\Domain\Payouts;

use App\Domain\Compliance\TaxForm;
use App\Domain\Integrations\IntegrationConfig;
use App\Domain\Integrations\IntegrationVault;
use App\Domain\Integrations\Provider;
use App\Domain\Integrations\TestResult;
use App\Domain\Payouts\PayQuicker\PayQuickerClient;
use App\Domain\Payouts\PayQuicker\PayQuickerRejected;
use Illuminate\Http\Client\ConnectionException;
use RuntimeException;
use Throwable;

/**
 * PayQuicker payouts (API v2). Each member becomes a PayQuicker payee once ("user-…" token, kept
 * on their payout account), then each approved payout is one payment from CNG's funding account,
 * deduplicated by our payout id. Statuses are read back hourly (cng:payouts-sync).
 */
final class PayQuickerProvider extends PendingApiProvider
{
    /** PayQuicker transfer statuses → ours. */
    public const STATUS = [
        'COMPLETED' => 'paid',
        'ACCEPTED' => 'sent', 'PENDING' => 'sent', 'SCHEDULED' => 'sent', 'VERIFICATION_HOLD' => 'sent',
        'PENDING_ACCEPTANCE' => 'sent', 'QUOTED' => 'sent',
        'FAILED' => 'failed', 'CANCELLED' => 'failed', 'EXPIRED' => 'failed', 'RETURNED' => 'failed', 'VOIDED' => 'failed',
    ];

    public function __construct(IntegrationVault $vault, private readonly PayQuickerClient $client)
    {
        parent::__construct($vault);
    }

    protected function provider(): Provider
    {
        return Provider::PayQuicker;
    }

    public function isReady(): bool
    {
        return preg_match('/^acct-[0-9a-f-]{36}$/i', $this->vault->config(Provider::PayQuicker)?->get('funding_account_token') ?? '') === 1;
    }

    public function send(Payout $payout, PayoutAccount $account): PayoutResult
    {
        $config = $this->config();

        try {
            $payee = $this->ensurePayee($account);
        } catch (Throwable $e) {
            return new PayoutResult('failed', null, 'The member\'s PayQuicker account could not be set up: '.$e->getMessage());
        }

        try {
            $payment = $this->client->pay($config, $payee, $payout->amount_cents, 'cng-payout-'.$payout->id, 'Charm Network Global commissions');
        } catch (PayQuickerRejected $e) {
            if ($e->isFinal() && $payout->attempts > 1) {
                // An earlier attempt may have reached PayQuicker before the connection dropped. Never return
                // the money to the wallet on a guess: leave it "sent" for finance to check in PayQuicker.
                return new PayoutResult('sent', null, 'Check in PayQuicker (payment cng-payout-'.$payout->id.'): a retry was refused, so the first attempt may have gone through. '.$e->getMessage());
            }

            if ($e->isFinal()) {
                return new PayoutResult('failed', null, 'PayQuicker refused the payment: '.$e->getMessage());
            }

            throw $e; // their side: the job retries; clientPaymentId stops a double payment
        }

        $status = self::STATUS[strtoupper((string) ($payment['status'] ?? ''))] ?? 'sent';

        return new PayoutResult($status, (string) ($payment['token'] ?? ''), 'PayQuicker '.($payment['status'] ?? 'accepted'));
    }

    /** The latest status of a payment already sent. */
    public function status(string $paymentToken): PayoutResult
    {
        $payment = $this->client->payment($this->config(), $paymentToken);
        $raw = strtoupper((string) ($payment['status'] ?? ''));

        return new PayoutResult(self::STATUS[$raw] ?? 'sent', $paymentToken, 'PayQuicker '.$raw);
    }

    /** Creates the member as a PayQuicker payee the first time, and remembers the token. */
    public function ensurePayee(PayoutAccount $account): string
    {
        if ($account->provider_token !== null) {
            return $account->provider_token;
        }

        $member = $account->member()->with('user')->firstOrFail();
        $form = TaxForm::query()->where(['member_id' => $member->id, 'status' => TaxForm::APPROVED])->latest('id')->first();
        [$first, $last] = array_pad(explode(' ', trim($form->legal_name ?? $member->user->name), 2), 2, '');
        $address = $form !== null ? $form->address : [];
        $email = str_contains($account->account_ref, '@') ? $account->account_ref : $member->user->email;

        $user = array_filter([
            'programUserId' => 'CNG-'.$member->id,
            'email' => $email,
            'firstName' => $first,
            'lastName' => $last !== '' ? $last : $first,
            'mobileNumber' => (string) $member->user->phone_e164,
            'currency' => 'USD',
            'country' => $form?->country,
            'addressLine1' => $address['line1'] ?? null,
            'city' => $address['city'] ?? null,
            'region' => $address['region'] ?? null,
            'postalCode' => $address['postal_code'] ?? null,
        ], fn ($v): bool => $v !== null && $v !== '');

        try {
            $token = $this->client->createUser($this->config(), $user);
        } catch (RuntimeException $e) {
            $account->forceFill(['provider_error' => mb_substr($e->getMessage(), 0, 255)])->save();

            throw $e;
        }

        $account->forceFill(['provider_token' => $token, 'provider_error' => null])->save();

        return $token;
    }

    public function test(IntegrationConfig $config): TestResult
    {
        if (! str_starts_with($config->get('api_base_url', 'https://'), 'https://')) {
            return TestResult::failed('The API address must start with https://.');
        }

        if (preg_match('/^acct-[0-9a-f-]{36}$/i', $config->get('funding_account_token')) !== 1) {
            return TestResult::failed('The funding account token should look like acct-xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx.');
        }

        try {
            $this->client->token($config, fresh: true);
            $response = $this->client->check($config);
        } catch (ConnectionException) {
            return TestResult::failed('Could not reach PayQuicker. Check the API address.');
        } catch (RuntimeException $e) {
            return TestResult::failed($e->getMessage().' Check the client ID and secret, and that they are for this '.($config->isLive() ? 'live' : 'sandbox').' address.');
        }

        return $response->successful()
            ? TestResult::ok('Connected to PayQuicker. The funding account was found, so approved payout batches will be sent from it.')
            : TestResult::failed('Signed in, but PayQuicker did not find the funding account (HTTP '.$response->status().'). Check the funding account token.');
    }

    private function config(): IntegrationConfig
    {
        return $this->vault->config(Provider::PayQuicker) ?? throw new RuntimeException('PayQuicker is not set up.');
    }
}
