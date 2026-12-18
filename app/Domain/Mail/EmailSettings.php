<?php

declare(strict_types=1);

namespace App\Domain\Mail;

use App\Domain\Integrations\ConnectionTester;
use App\Domain\Integrations\IntegrationConfig;
use App\Domain\Integrations\IntegrationVault;
use App\Domain\Integrations\Provider;
use App\Domain\Integrations\TestResult;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * The Email connection (A15). Postmark, SendGrid, Amazon SES and Mailgun are all used through
 * their SMTP service, so no extra packages are needed and any SMTP provider works. When it is
 * saved, every email the platform sends uses it; until then the server's mail settings apply.
 */
final class EmailSettings implements ConnectionTester
{
    public const MAILER = 'cng';

    public function __construct(private readonly IntegrationVault $vault, private readonly Config $config) {}

    /** Points Laravel's mailer at the saved provider (called when the mail manager is first used). */
    public function apply(): void
    {
        $saved = $this->vault->config(Provider::Email);

        if ($saved === null) {
            return;
        }

        $this->configure(self::MAILER, $saved);
        $this->config->set('mail.default', self::MAILER);
        $this->config->set('mail.from', ['address' => $saved->get('from_address'), 'name' => $saved->get('from_name', 'Charm Network Global')]);
    }

    /** Whether email can actually leave the platform: a saved Email connection, or a real server mailer (not "log"). */
    public function canSend(): bool
    {
        return $this->vault->config(Provider::Email) !== null
            || ! in_array((string) $this->config->get('mail.default'), ['log', 'array'], true);
    }

    public function test(IntegrationConfig $config): TestResult
    {
        $mailer = self::MAILER.'_test_'.$config->mode->value;
        $this->configure($mailer, $config);
        $to = $config->get('from_address');

        try {
            Mail::mailer($mailer)->raw(
                "This is a test email from the Charm Network Global platform.\n\nIf you can read this, email sending through ".$config->get('service').' works.',
                fn ($message) => $message->to($to)->from($to, $config->get('from_name', 'Charm Network Global'))->subject('CNG test email'),
            );
        } catch (Throwable $e) {
            return TestResult::failed('The provider refused the email: '.mb_substr($e->getMessage(), 0, 240));
        }

        return TestResult::ok("Test email sent to {$to}. Check that inbox (and spam) to be sure it arrived.");
    }

    private function configure(string $name, IntegrationConfig $c): void
    {
        $this->config->set("mail.mailers.{$name}", [
            'transport' => 'smtp',
            'scheme' => $c->get('encryption') === 'ssl' ? 'smtps' : 'smtp',
            'host' => $c->get('host'),
            'port' => (int) $c->get('port', '587'),
            'username' => $c->get('username'),
            'password' => $c->get('password'),
            'timeout' => 20,
            'local_domain' => parse_url((string) config('app.url'), PHP_URL_HOST) ?: null,
        ]);
    }
}
