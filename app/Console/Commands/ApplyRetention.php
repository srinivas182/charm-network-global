<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Privacy\DataRetention;
use Illuminate\Console\Command;

final class ApplyRetention extends Command
{
    protected $signature = 'cng:retention {--dry-run : Only count what would be removed}';

    protected $description = 'Remove personal data past its keeping period (config/cng-retention.php)';

    public function handle(DataRetention $retention): int
    {
        $counts = $retention->run((bool) $this->option('dry-run'));
        $policy = $retention->policy();

        $this->table(['Data', 'Kept for', $this->option('dry-run') ? 'Would remove' : 'Removed'], array_map(fn (string $key): array => [
            DataRetention::LABELS[$key],
            $key === 'privacy_exports' ? 'until the download expires' : ($policy[$key] === null ? 'kept (not set)' : $policy[$key].' days'),
            (string) ($counts[$key] ?? '—'),
        ], array_keys(DataRetention::LABELS)));

        return self::SUCCESS;
    }
}
