<?php

declare(strict_types=1);

namespace App\Domain\Security;

use App\Domain\Integrations\ConnectionTester;
use App\Domain\Integrations\IntegrationConfig;
use App\Domain\Integrations\TestResult;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as Http;

final class TwilioConnectionTester implements ConnectionTester
{
    public function __construct(private readonly Http $http) {}

    public function test(IntegrationConfig $config): TestResult
    {
        try {
            $response = $this->http->timeout(15)
                ->withBasicAuth($config->get('account_sid'), $config->get('auth_token'))
                ->get('https://verify.twilio.com/v2/Services/'.rawurlencode($config->get('verify_service_sid')));
        } catch (ConnectionException) {
            return TestResult::failed('Could not reach Twilio. Check the server\'s internet connection and try again.');
        }

        return match (true) {
            $response->successful() => TestResult::ok('Twilio accepted the keys. Verify service "'.$response->json('friendly_name', 'Verify').'" is ready.'),
            $response->status() === 404 => TestResult::failed('The keys work, but the Verify service SID was not found in this account.'),
            default => TestResult::failed('Twilio did not accept the Account SID and auth token.'),
        };
    }
}
