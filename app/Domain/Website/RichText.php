<?php

declare(strict_types=1);

namespace App\Domain\Website;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Cleans text written in the website editor: only headings, paragraphs, lists, quotes, emphasis and
 * links survive. Scripts, styles, event handlers, images and javascript: links are removed.
 */
final class RichText
{
    private ?HtmlSanitizer $sanitizer = null;

    public function clean(string $html): string
    {
        $this->sanitizer ??= new HtmlSanitizer(
            (new HtmlSanitizerConfig)
                ->allowElement('p')->allowElement('br')->allowElement('hr')
                ->allowElement('h2')->allowElement('h3')->allowElement('h4')
                ->allowElement('strong')->allowElement('b')->allowElement('em')->allowElement('i')->allowElement('u')->allowElement('s')
                ->allowElement('ul')->allowElement('ol')->allowElement('li')
                ->allowElement('blockquote')->allowElement('code')
                ->allowElement('a', ['href'])
                ->allowLinkSchemes(['https', 'http', 'mailto', 'tel'])
                ->allowRelativeLinks()
                ->forceAttribute('a', 'rel', 'noopener')
                ->withMaxInputLength(200_000),
        );

        return trim($this->sanitizer->sanitize($html));
    }

    /** Plain words of a block of HTML (for claim checks, search and excerpts). */
    public static function plain(string $html): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', $html)), ENT_QUOTES | ENT_HTML5)));
    }
}
