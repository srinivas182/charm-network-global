<?php

declare(strict_types=1);

namespace App\Domain\Help;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One question or answer in a help conversation.
 *
 * Sources: fact (from the member's own records), article (a help article), ai (worded by the
 * AI provider from approved content), refusal (earnings predictions), fallback (no answer).
 *
 * @property int $id
 * @property int $help_conversation_id
 * @property string $role
 * @property string $body
 * @property string|null $source
 * @property string|null $intent
 * @property int|null $help_article_id
 * @property array{route: string, label: string}|null $link
 * @property string $status
 * @property bool|null $helpful
 * @property CarbonImmutable|null $created_at
 * @property-read HelpConversation $conversation
 * @property-read HelpArticle|null $article
 */
final class HelpMessage extends Model
{
    public const USER = 'user';

    public const ASSISTANT = 'assistant';

    public const READY = 'ready';

    public const PENDING = 'pending';

    protected $guarded = ['id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['link' => 'array', 'helpful' => 'boolean', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<HelpConversation, $this> */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(HelpConversation::class, 'help_conversation_id');
    }

    /** @return BelongsTo<HelpArticle, $this> */
    public function article(): BelongsTo
    {
        return $this->belongsTo(HelpArticle::class, 'help_article_id');
    }
}
