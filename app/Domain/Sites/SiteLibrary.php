<?php

declare(strict_types=1);

namespace App\Domain\Sites;

/**
 * What a member website can be built from: eight designs (Minimal added in Sprint 24a; Elegant, Fresh,
 * Boutique and Spotlight in 25g), a curated colour palette, two type styles, the section types and
 * their layouts, CNG-approved banners, and the FAQ answers CNG approves. Keeping choices curated is
 * what keeps every site professional, whoever builds it.
 */
final class SiteLibrary
{
    public const TEMPLATES = ['modern', 'classic', 'bold', 'minimal', 'elegant', 'fresh', 'boutique', 'spotlight'];

    public const ACCENTS = ['crimson', 'noir', 'emerald', 'navy', 'plum', 'coral', 'gold', 'slate', 'teal', 'rose', 'forest', 'indigo'];

    /** Sprint 25g · Layouts a member can pick per section ("auto" follows the design). */
    public const LAYOUTS = [
        'hero' => ['auto', 'photo-right', 'photo-left', 'centered'],
        'story' => ['auto', 'left', 'centered'],
        'books' => ['auto', 'image-left', 'image-right', 'stacked'],
        'clothing' => ['auto', 'image-left', 'image-right', 'stacked'],
        'how' => ['auto', 'grid', 'list'],
    ];

    /** Accent and heading style each design starts with. */
    public const TEMPLATE_THEME = [
        'modern' => ['crimson', 'sans'], 'classic' => ['noir', 'serif'], 'bold' => ['crimson', 'sans'], 'minimal' => ['slate', 'sans'],
        'elegant' => ['gold', 'serif'], 'fresh' => ['teal', 'sans'], 'boutique' => ['rose', 'serif'], 'spotlight' => ['indigo', 'sans'],
    ];

    public const FONTS = ['sans', 'serif'];

    public const LANGUAGES = ['en', 'es'];

    /** Section types, the text fields each one has, and each field's maximum length. */
    public const SECTIONS = [
        'hero' => ['headline' => 80, 'subheadline' => 240, 'cta' => 10],
        'story' => ['title' => 60, 'body' => 1500],
        'books' => ['title' => 60, 'note' => 240],
        'clothing' => ['title' => 60, 'note' => 240],
        'how' => ['title' => 60],
        'faq' => ['title' => 60],
        'video' => ['title' => 60, 'url' => 200],
        'social' => ['instagram' => 120, 'facebook' => 120, 'tiktok' => 120, 'youtube' => 120, 'whatsapp' => 20],
        'contact' => ['title' => 60, 'intro' => 240],
        'join' => ['title' => 60, 'text' => 300],
        'banner' => [], // Sprint 25g · a CNG-approved banner, chosen from the library; members cannot reword it
    ];

    public const CTAS = ['books', 'shop', 'join', 'contact'];

    /** Questions and answers approved by CNG. Members choose which to show; they cannot edit them. TO BE CONFIRMED by CNG. */
    public const FAQ = [
        'what_is_cng' => ['q' => 'What is Charm Network Global?', 'a' => 'A company that sells books and the Billy Isaac clothing collection through independent distributors like me.'],
        'books_price' => ['q' => 'What does the Books Package cost?', 'a' => ':books_price for one book, as a monthly auto-ship or a one-time purchase, plus shipping.'],
        'cancel' => ['q' => 'Can I cancel?', 'a' => 'Yes. You can cancel within 3 business days for a full refund, and you can stop auto-ship at any time from your back office.'],
        'income' => ['q' => 'How much do distributors earn?', 'a' => 'Most members earn little or nothing. Read the Income Disclosure Statement to see what members actually earned.'],
        'clothing_credit' => ['q' => 'If I buy clothing, who gets credit?', 'a' => 'Orders through my link are credited to me as your distributor, and my link takes 20% off with my member code.'],
        'who_can_join' => ['q' => 'Who can join?', 'a' => 'Anyone 18 or older can join as an independent distributor.'],
    ];

    /**
     * A complete starting site for a template, written for the member, so it can be published as is.
     *
     * @return array<string, mixed>
     */
    public static function starter(string $template, string $firstName, string $language = 'en'): array
    {
        $es = $language === 'es';
        $s = fn (string $type, array $data, bool $enabled = true): array => ['id' => $type, 'type' => $type, 'enabled' => $enabled, 'data' => $data];

        $sections = [
            $s('hero', ['headline' => $es ? "Hola, soy {$firstName}" : "Hi, I'm {$firstName}",
                'subheadline' => $es ? 'Comparto los libros y la ropa de Charm Network Global que de verdad me encantan. Echa un vistazo y pregúntame lo que quieras.'
                    : 'I share the books and clothing from Charm Network Global that I genuinely love. Have a look around, and ask me anything.',
                'cta' => 'books']),
            $s('story', ['title' => $es ? 'Por qué me uní' : 'Why I joined',
                'body' => $es ? 'Me uní a Charm Network Global porque me encantan los libros y la colección de ropa Billy Isaac, y disfruto compartiéndolos con amigos y familia.'
                    : 'I joined Charm Network Global because I love the books and the Billy Isaac clothing collection, and I enjoy sharing them with friends and family.']),
            $s('books', ['title' => $es ? 'El paquete de libros' : 'The Books Package', 'note' => $es ? 'Un libro cada mes, entregado en tu puerta.' : 'One book each month, delivered to your door.']),
            $s('clothing', ['title' => $es ? 'La colección Billy Isaac' : 'The Billy Isaac collection',
                'note' => $es ? 'Compra la colección a través de mi enlace: mi código de miembro te da un 20% de descuento.' : 'Shop the collection through my link: my member code takes 20% off.']),
            $s('how', ['title' => $es ? 'Cómo funciona' : 'How it works']),
            $s('video', ['title' => $es ? 'Mira esto' : 'Watch', 'url' => ''], false),
            $s('faq', ['title' => $es ? 'Preguntas frecuentes' : 'Questions', 'items' => ['what_is_cng', 'books_price', 'cancel', 'income']]),
            $s('social', ['instagram' => '', 'facebook' => '', 'tiktok' => '', 'youtube' => '', 'whatsapp' => ''], false),
            $s('contact', ['title' => $es ? 'Pregúntame' : 'Ask me a question', 'intro' => $es ? 'Deja tus datos y te responderé pronto.' : "Leave your details and I'll get back to you soon."]),
            $s('join', ['title' => $es ? 'Únete a mi equipo' : 'Join my team',
                'text' => $es ? 'La membresía es anual. Las comisiones vienen solo de compras de productos, nunca de inscripciones.'
                    : 'Membership is yearly. Commissions come only from product purchases, never from sign-ups.']),
            $s('banner', ['banner' => ''], false),
        ];

        // Each design starts with a different order and look.
        if ($template === 'bold') {
            $sections = self::reorder($sections, ['hero', 'clothing', 'books', 'story', 'how', 'video', 'faq', 'social', 'contact', 'join']);
        } elseif ($template === 'minimal') {
            $sections = self::reorder($sections, ['hero', 'books', 'clothing', 'story', 'faq', 'contact', 'how', 'video', 'social', 'join']);
        } elseif ($template === 'classic' || $template === 'elegant') {
            $sections = self::reorder($sections, ['hero', 'story', 'books', 'how', 'clothing', 'faq', 'video', 'social', 'join', 'contact']);
        } elseif ($template === 'boutique') {
            $sections = self::reorder($sections, ['hero', 'clothing', 'story', 'books', 'social', 'faq', 'contact', 'how', 'video', 'join']);
        } elseif ($template === 'spotlight') {
            $sections = self::reorder($sections, ['hero', 'video', 'story', 'books', 'clothing', 'how', 'faq', 'contact', 'social', 'join']);
        }

        [$accent, $font] = self::TEMPLATE_THEME[$template] ?? self::TEMPLATE_THEME['modern'];

        return [
            'template' => $template,
            'theme' => ['accent' => $accent, 'font' => $font],
            'language' => $language,
            'description' => $es ? "Libros y ropa de Charm Network Global con {$firstName}." : "Books and clothing from Charm Network Global with {$firstName}.",
            'sections' => $sections,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $sections
     * @param  list<string>  $order
     * @return list<array<string, mixed>>
     */
    private static function reorder(array $sections, array $order): array
    {
        usort($sections, fn (array $a, array $b): int => array_search($a['type'], $order, true) <=> array_search($b['type'], $order, true));

        return $sections;
    }
}
