<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Operations\GoLiveCheck;
use Illuminate\Console\Command;

/** Cut-over runbook step: lists every go-live check and fails if a required one is not met. */
final class GoLiveCheckCommand extends Command
{
    protected $signature = 'cng:go-live-check';

    protected $description = 'Check the platform is ready for real members and real money';

    public function handle(GoLiveCheck $check): int
    {
        $rows = array_map(fn (array $c): array => [
            $c['ok'] ? '<info>✓</info>' : ($c['required'] ? '<error>✗</error>' : '<comment>!</comment>'),
            $c['group'],
            $c['label'],
            $c['ok'] ? '' : $c['detail'],
        ], $check->run());

        $this->table(['', 'Area', 'Check', 'To do'], $rows);

        if ($check->ready()) {
            $this->info('Ready for go-live.');

            return self::SUCCESS;
        }

        $this->error('Not ready: fix the items marked ✗.');

        return self::FAILURE;
    }
}
