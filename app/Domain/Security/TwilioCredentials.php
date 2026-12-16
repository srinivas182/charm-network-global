<?php

declare(strict_types=1);

namespace App\Domain\Security;

use App\Domain\Integrations\IntegrationConfig;

/**
 * Who the platform signs in to Twilio's API as. Twilio accepts the Account SID + Auth Token, or an
 * API key (SK… + its secret), which can be revoked on its own. The Auth Token is still needed to
 * check that incoming texts (STOP / HELP) really come from Twilio.
 */
final class TwilioCredentials
{
    /** @return array{0: string, 1: string} username, password for HTTP basic auth */
    public static function for(IntegrationConfig $config): array
    {
        $keySid = $config->get('api_key_sid');
        $keySecret = $config->get('api_key_secret');

        return $keySid !== '' && $keySecret !== ''
            ? [$keySid, $keySecret]
            : [$config->get('account_sid'), $config->get('auth_token')];
    }
}
