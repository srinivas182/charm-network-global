<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Help\ImportZendeskHelp;
use App\Domain\Support\ZendeskClient;
use Illuminate\Console\Command;

/** Sprint 29f · Daily: brings new and changed Zendesk Help Center articles into the help center. */
final class ImportZendeskHelpCenter extends Command
{
    protected $signature = 'cng:zendesk-help-import';

    protected $description = 'Import Zendesk Help Center articles for the help assistant';

    public function handle(ZendeskClient $zendesk): int
    {
        if (! $zendesk->isConfigured()) {
            $this->info('Zendesk is not connected; nothing to import.');

            return self::SUCCESS;
        }

        ImportZendeskHelp::dispatch();
        $this->info('Zendesk Help Center import queued.');

        return self::SUCCESS;
    }
}
