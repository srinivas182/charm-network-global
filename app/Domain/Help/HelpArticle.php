<?php

declare(strict_types=1);

namespace App\Domain\Help;

use Illuminate\Database\Eloquent\Model;

/**
 * A help center article, in English and Spanish, approved by CNG.
 *
 * @property int $id
 * @property string $slug
 * @property string $topic
 * @property array<string, string> $title
 * @property array<string, string> $body
 * @property array<string, list<string>> $keywords
 * @property string|null $screen
 * @property bool $published
 * @property int $sort
 * @property int $views
 * @property int $helpful
 * @property int $unhelpful
 */
final class HelpArticle extends Model
{
    /** Topics, in the order the help center shows them. */
    public const TOPICS = [
        'getting_started' => 'Getting started',
        'books' => 'Books and auto-ship',
        'money' => 'Commissions and payouts',
        'team' => 'Your team and sharing',
        'account' => 'Account, privacy, and security',
    ];

    /** Screens an article (or answer) can link to: route name => label. */
    public const SCREENS = [
        'dashboard' => 'Dashboard',
        'member.books' => 'Books & auto-ship',
        'member.wallet' => 'Wallet & payouts',
        'member.commissions' => 'Commission history',
        'kyc-tax' => 'KYC & tax forms',
        'member.team' => 'My team',
        'member.share' => 'Share your link',
        'member.website' => 'My website',
        'member.academy' => 'Academy',
        'security' => 'Security & privacy',
        'member.support' => 'Support',
        'member.annual-fee' => 'Annual fee',
        'income-disclosure' => 'Income Disclosure Statement',
    ];

    protected $guarded = ['id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['title' => 'array', 'body' => 'array', 'keywords' => 'array', 'published' => 'boolean'];
    }

    /** The article's title in a language, falling back to English then Spanish. */
    public function titleIn(string $locale): string
    {
        return self::pick($this->title, $locale);
    }

    public function bodyIn(string $locale): string
    {
        return self::pick($this->body, $locale);
    }

    /** @param  array<string, string>  $texts */
    public static function pick(array $texts, string $locale): string
    {
        foreach ([$locale, 'en', 'es'] as $l) {
            if (($texts[$l] ?? '') !== '') {
                return $texts[$l];
            }
        }

        return '';
    }
}
