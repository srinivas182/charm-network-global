<?php

declare(strict_types=1);

namespace App\Domain\Sites;

use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Sprint 29b · Website wording approved by CNG (William, 27 Dec 2026: "we can not allow editable text … there has to be
 * multi preformatted messages to select from"; decision: approved messages, plus custom text only after CNG approval).
 *
 * Members choose each piece of visible text from this library. A message can contain {first_name}, filled with the
 * member's first name. Text a member writes themselves goes to staff review (A19) before it can go live; once
 * approved, that exact text stays approved for their site.
 */
final class SiteMessages
{
    /** Every piece of text a visitor reads, as "section.field", with its label for staff. */
    public const SLOTS = [
        'description' => 'Search & sharing description',
        'hero.headline' => 'Top: headline',
        'hero.subheadline' => 'Top: introduction',
        'story.title' => 'My story: title',
        'story.body' => 'My story: text',
        'books.title' => 'Books: title',
        'books.note' => 'Books: short note',
        'clothing.title' => 'Clothing: title',
        'clothing.note' => 'Clothing: short note',
        'how.title' => 'How it works: title',
        'faq.title' => 'Questions: title',
        'contact.title' => 'Ask me: title',
        'contact.intro' => 'Ask me: introduction',
        'join.title' => 'Join: title',
        'join.text' => 'Join: text',
    ];

    public function __construct(private readonly ClaimChecker $checker, private readonly AuditLogger $audit) {}

    /**
     * The approved messages for a language, filled with the member's first name.
     *
     * @return array<string, list<string>> slot => messages
     */
    public function forMember(string $language, string $firstName): array
    {
        $out = array_fill_keys(array_keys(self::SLOTS), []);

        foreach ($this->active()->where('language', $language) as $message) {
            $out[$message->slot][] = self::fill($message->text, $firstName);
        }

        return $out;
    }

    /**
     * Text on the site that is neither an approved message (in any language) nor text staff already approved for this site.
     *
     * @return array<string, string> slot => text
     */
    public function custom(MemberSite $site, string $firstName): array
    {
        $approved = [];
        foreach ($this->active() as $message) {
            $approved[$message->slot][self::fill($message->text, $firstName)] = true;
        }
        $already = is_array($site->approved_texts) ? $site->approved_texts : [];

        $custom = [];
        foreach (SiteContent::texts($site->draft) as $slot => $text) {
            if ($text === '' || isset($approved[$slot][$text]) || ($already[$slot] ?? null) === $text) {
                continue;
            }
            $custom[$slot] = $text;
        }

        return $custom;
    }

    /**
     * Adds or changes a message (wording checked by the claim checker; audited).
     *
     * @param  array{slot: string, language: string, text: string, active: bool}  $data
     * @return list<array{field: string, category: string, phrase: string}> claim-checker flags (nothing saved when not empty)
     */
    public function save(?SiteMessage $message, array $data, string $reason, User $actor): array
    {
        if (! isset(self::SLOTS[$data['slot']]) || ! in_array($data['language'], SiteLibrary::LANGUAGES, true)) {
            throw new InvalidArgumentException('Unknown place or language for the message.');
        }

        $flags = $this->checker->check(['message' => $data['text']]);
        if ($flags !== []) {
            return $flags;
        }

        $message ??= new SiteMessage(['created_by' => $actor->id, 'sort' => (int) SiteMessage::query()->where('slot', $data['slot'])->max('sort') + 1]);
        $before = $message->exists ? $message->only(['slot', 'language', 'text', 'active']) : null;
        $message->fill($data)->save();
        $this->audit->record($before === null ? 'site.message_added' : 'site.message_changed', $message, $reason, ['before' => $before, 'after' => $message->only(['slot', 'language', 'text', 'active'])], $actor);

        return [];
    }

    public static function fill(string $text, string $firstName): string
    {
        return str_replace('{first_name}', $firstName, $text);
    }

    /** @return Collection<int, SiteMessage> */
    private function active(): Collection
    {
        return SiteMessage::query()->where('active', true)->orderBy('sort')->orderBy('id')->get();
    }
}
