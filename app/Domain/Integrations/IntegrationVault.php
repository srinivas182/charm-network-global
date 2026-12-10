<?php

declare(strict_types=1);

namespace App\Domain\Integrations;

use App\Domain\Help\AiClient;
use App\Domain\Mail\EmailSettings;
use App\Domain\Marketing\MailchimpClient;
use App\Domain\Markets\FxClient;
use App\Domain\Payments\Nmi\NmiGateway;
use App\Domain\Payments\Stripe\StripeGateway;
use App\Domain\Payouts\PaymentureProvider;
use App\Domain\Payouts\PayQuickerProvider;
use App\Domain\Printing\LuluClient;
use App\Domain\Security\TwilioConnectionTester;
use App\Domain\Shopify\ShopifyClient;
use App\Domain\Support\ZendeskClient;
use App\Domain\Tax\AvalaraTax;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\QueryException;
use LogicException;

/**
 * Stores and hands out the provider keys CNG enters in the back office (A15).
 *
 * - Values are encrypted at rest with the application key.
 * - Saved secrets never go back to the browser: the screen shows only the last four
 *   characters, and an empty secret box on save means "keep the saved one".
 * - Saving changes clears the last test result, so "Go live" always uses tested keys.
 * - Every change is audited with the names of the fields changed, never the values.
 */
final class IntegrationVault
{
    /** @var array<string, IntegrationConfig|null> */
    private array $resolved = [];

    public function __construct(private readonly Container $container, private readonly AuditLogger $audit) {}

    /** The keys in use for a provider, or null when it is not fully set up. */
    public function config(Provider $provider): ?IntegrationConfig
    {
        if (array_key_exists($provider->value, $this->resolved)) {
            return $this->resolved[$provider->value];
        }

        try {
            $config = $this->configFor($provider, $this->mode($provider));
        } catch (QueryException) {
            $config = null; // tables not migrated yet (first install)
        }

        return $this->resolved[$provider->value] = $config;
    }

    public function mode(Provider $provider): Mode
    {
        $state = IntegrationState::query()->find($provider->value);

        return Mode::tryFrom((string) $state?->active_mode) ?? Mode::Sandbox;
    }

    public function configFor(Provider $provider, Mode $mode): ?IntegrationConfig
    {
        $values = $this->account($provider, $mode)->values ?? [];

        foreach (IntegrationCatalog::fields($provider) as $field) {
            if ($field->required && ($values[$field->key] ?? '') === '' && $field->default === null) {
                return null;
            }

            if (($values[$field->key] ?? '') === '' && $field->default !== null) {
                $values[$field->key] = $field->default;
            }
        }

        return new IntegrationConfig($provider, $mode, $values);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return list<string> the names of the fields that changed
     */
    public function save(Provider $provider, Mode $mode, array $input, User $actor): array
    {
        $account = $this->account($provider, $mode) ?? new IntegrationAccount(['provider' => $provider->value, 'mode' => $mode->value]);
        $current = $account->values ?? [];
        $next = $current;

        foreach (IntegrationCatalog::fields($provider) as $field) {
            if (! array_key_exists($field->key, $input)) {
                continue; // not sent = unchanged
            }

            $value = trim((string) $input[$field->key]);

            if ($field->secret && $value === '') {
                continue; // empty secret box = keep the saved secret
            }

            if (str_ends_with($field->key, '_url') && $value !== '') {
                OutboundAddress::assertAllowed($provider, $field->key, $value);
            }

            $next[$field->key] = $value;
        }

        $changed = array_keys(array_diff_assoc($next, $current) + array_diff_key($current, $next));

        if ($changed === []) {
            return [];
        }

        $account->forceFill([
            'values' => $next,
            'tested_at' => null,
            'test_passed' => null,
            'test_message' => null,
            'updated_by' => $actor->id,
        ])->save();

        $this->forget($provider);
        $this->audit->record('integration.keys_changed', $provider->value, null, ['mode' => $mode->value, 'fields' => $changed], $actor);

        return $changed;
    }

    public function test(Provider $provider, Mode $mode, User $actor): TestResult
    {
        $config = $this->configFor($provider, $mode);

        $result = $config === null
            ? TestResult::failed('Fill in every required box and save first.')
            : $this->tester($provider)->test($config);

        $account = $this->account($provider, $mode);
        $account?->forceFill([
            'tested_at' => now(),
            'test_passed' => $result->passed,
            'test_message' => mb_substr($result->message, 0, 500),
        ])->save();

        $this->audit->record('integration.tested', $provider->value, null, ['mode' => $mode->value, 'passed' => $result->passed], $actor);

        return $result;
    }

    /** Switches a provider to its live keys. The live keys must have passed a test since they were last saved. */
    public function goLive(Provider $provider, User $actor, string $reason): void
    {
        $account = $this->account($provider, Mode::Live);

        if ($account === null || $account->test_passed !== true) {
            throw new LogicException('Save the live keys and pass Test connection before going live.');
        }

        IntegrationState::query()->updateOrCreate(['provider' => $provider->value], ['active_mode' => Mode::Live->value, 'live_since' => now()]);
        $this->forget($provider);
        $this->audit->record('integration.went_live', $provider->value, $reason, [], $actor);
    }

    public function useSandbox(Provider $provider, User $actor, string $reason): void
    {
        IntegrationState::query()->updateOrCreate(['provider' => $provider->value], ['active_mode' => Mode::Sandbox->value, 'live_since' => null]);
        $this->forget($provider);
        $this->audit->record('integration.switched_to_sandbox', $provider->value, $reason, [], $actor);
    }

    /**
     * What the A15 screen may show: field values for non-secrets, and only "saved, ends in …" for secrets.
     *
     * @return array<string, mixed>
     */
    public function summary(Provider $provider): array
    {
        $modes = [];

        foreach (Mode::cases() as $mode) {
            $account = $this->account($provider, $mode);
            $values = $account->values ?? [];
            $fields = [];

            foreach (IntegrationCatalog::fields($provider) as $field) {
                $value = (string) ($values[$field->key] ?? '');
                $fields[$field->key] = $field->secret
                    ? ['saved' => $value !== '', 'hint' => $value === '' ? null : '•••• '.mb_substr($value, -4)]
                    : ['saved' => $value !== '', 'value' => $value === '' ? ($field->default ?? '') : $value];
            }

            $modes[$mode->value] = [
                'fields' => $fields,
                'complete' => $this->configFor($provider, $mode) !== null,
                'testedAt' => $account?->tested_at?->toIso8601String(),
                'testPassed' => $account?->test_passed,
                'testMessage' => $account?->test_message,
            ];
        }

        $state = IntegrationState::query()->find($provider->value);

        return [
            'provider' => $provider->value,
            'label' => $provider->label(),
            'activeMode' => $this->mode($provider)->value,
            'liveSince' => $state?->live_since?->toIso8601String(),
            'modes' => $modes,
        ];
    }

    private function account(Provider $provider, Mode $mode): ?IntegrationAccount
    {
        return IntegrationAccount::query()->where(['provider' => $provider->value, 'mode' => $mode->value])->first();
    }

    private function tester(Provider $provider): ConnectionTester
    {
        $class = match ($provider) {
            Provider::Nmi => NmiGateway::class,
            Provider::Avalara => AvalaraTax::class,
            Provider::Lulu => LuluClient::class,
            Provider::Shopify => ShopifyClient::class,
            Provider::Twilio => TwilioConnectionTester::class,
            Provider::Stripe => StripeGateway::class,
            Provider::Paymenture => PaymentureProvider::class,
            Provider::PayQuicker => PayQuickerProvider::class,
            Provider::Email => EmailSettings::class,
            Provider::Zendesk => ZendeskClient::class,
            Provider::Mailchimp => MailchimpClient::class,
            Provider::Ai => AiClient::class,
            Provider::Fx => FxClient::class,
        };

        /** @var ConnectionTester */
        return $this->container->make($class);
    }

    private function forget(Provider $provider): void
    {
        unset($this->resolved[$provider->value]);
    }
}
