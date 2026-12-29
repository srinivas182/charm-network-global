<?php

declare(strict_types=1);

namespace App\Domain\Help;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Sprint 29f · Imports the Zendesk Help Center on the queue, with retries. */
final class ImportZendeskHelp implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public int $uniqueFor = 600;

    public function __construct(public readonly ?int $actorId = null) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [120, 900];
    }

    public function handle(ZendeskHelpImport $import): void
    {
        $import->run($this->actorId === null ? null : User::query()->find($this->actorId));
    }
}
