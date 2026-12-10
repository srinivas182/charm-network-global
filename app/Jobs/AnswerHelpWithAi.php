<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Help\HelpAssistant;
use App\Domain\Help\HelpMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/** Words one help answer with AI, off the request (CLAUDE.md rule 8). */
final class AnswerHelpWithAi implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 40;

    public function __construct(public readonly int $messageId) {}

    public function handle(HelpAssistant $assistant): void
    {
        $message = HelpMessage::query()->find($this->messageId);
        if ($message !== null) {
            $assistant->completeWithAi($message);
        }
    }

    public function failed(?Throwable $e): void
    {
        HelpMessage::query()->whereKey($this->messageId)->where('status', HelpMessage::PENDING)->update([
            'status' => HelpMessage::READY,
            'source' => 'fallback',
            'body' => 'Sorry, I could not answer that just now. Please try again, or talk to a person.',
        ]);
    }
}
