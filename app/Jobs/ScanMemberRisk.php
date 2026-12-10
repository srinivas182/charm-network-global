<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Risk\RiskScanner;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Checks one member for fraud signals after a purchase, a tax form or a chargeback. */
final class ScanMemberRisk implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $uniqueFor = 60;

    public function __construct(public readonly int $memberId) {}

    public function uniqueId(): string
    {
        return (string) $this->memberId;
    }

    public function handle(RiskScanner $scanner): void
    {
        $scanner->scanMember($this->memberId);
    }
}
