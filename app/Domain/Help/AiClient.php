<?php

declare(strict_types=1);

namespace App\Domain\Help;

use App\Domain\Integrations\ConnectionTester;
use App\Domain\Integrations\IntegrationConfig;
use App\Domain\Integrations\IntegrationVault;
use App\Domain\Integrations\Provider;
use App\Domain\Integrations\TestResult;
use App\Support\Clock\PlatformClock;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Client\Response;

/**
 * Optional AI wording for the help assistant (Anthropic Messages API), on CNG's own account.
 * Called only from a queued job, with a monthly question limit set by CNG.
 */
final class AiClient implements ConnectionTester
{
    private const URL = 'https://api.anthropic.com/v1/messages';

    public function __construct(private readonly Http $http, private readonly IntegrationVault $vault, private readonly PlatformClock $clock) {}

    /** True when keys are saved and this month's limit is not used up. */
    public function isAvailable(): bool
    {
        $config = $this->vault->config(Provider::Ai);
        if ($config === null) {
            return false;
        }

        $limit = max(0, (int) $config->get('monthly_limit', '5000'));
        $start = $this->clock->now()->startOfMonth()->utc();

        return HelpMessage::query()->where('source', 'ai')->where('created_at', '>=', $start)->count() < $limit;
    }

    /** The model's reply, or null when the call fails. */
    public function reply(string $system, string $user): ?string
    {
        $config = $this->vault->config(Provider::Ai);
        if ($config === null) {
            return null;
        }

        try {
            $response = $this->send($config, $system, $user, 400);
        } catch (ConnectionException) {
            return null;
        }

        if (! $response->successful()) {
            return null;
        }

        $text = $response->json('content.0.text');

        return is_string($text) ? trim($text) : null;
    }

    public function test(IntegrationConfig $config): TestResult
    {
        try {
            $response = $this->send($config, 'Reply with the single word: ready', 'Are you ready?', 10);
        } catch (ConnectionException $e) {
            return TestResult::failed('Could not reach Anthropic: '.$e->getMessage());
        }

        return match (true) {
            $response->successful() => TestResult::ok('Connected. The help assistant can word answers.'),
            $response->status() === 401 => TestResult::failed('Anthropic did not accept the API key.'),
            $response->status() === 404 => TestResult::failed('Anthropic does not know that model name.'),
            default => TestResult::failed('Anthropic answered with status '.$response->status().'.'),
        };
    }

    private function send(IntegrationConfig $config, string $system, string $user, int $maxTokens): Response
    {
        return $this->http->timeout(25)->withHeaders([
            'x-api-key' => $config->get('api_key'),
            'anthropic-version' => '2023-06-01',
        ])->acceptJson()->post(self::URL, [
            'model' => $config->get('model', 'claude-haiku-5-5'),
            'max_tokens' => $maxTokens,
            'system' => $system,
            'messages' => [['role' => 'user', 'content' => $user]],
        ]);
    }
}
