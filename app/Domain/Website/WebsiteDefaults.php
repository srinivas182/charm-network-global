<?php

declare(strict_types=1);

namespace App\Domain\Website;

use Illuminate\Support\Str;

/**
 * The starting website: home, About, The Books, Opportunity, Contact and the legal pages.
 * Installed once (pages that already exist are never touched). Everything is editable in A26.
 * Legal pages are professional templates marked "needs review": TO BE CONFIRMED by CNG's counsel.
 * No income or lifestyle claims anywhere; earnings questions point to the Income Disclosure Statement.
 */
final class WebsiteDefaults
{
    public function __construct(private readonly Content $content) {}

    public function install(): void
    {
        foreach ($this->pages() as $slug => $page) {
            if (SitePage::query()->where('slug', $slug)->exists()) {
                continue;
            }
            $content = $this->content->page($page['content']);
            SitePage::query()->create([
                'slug' => $slug,
                'kind' => $page['kind'],
                'draft' => $content,
                'published' => $content,
                'published_at' => now(),
                'nav' => $page['nav'],
                'nav_order' => $page['order'],
                'needs_review' => $page['kind'] === 'legal',
            ]);
        }
    }

    /**
     * @return array<string, array{kind: string, nav: string, order: int, content: array<string, mixed>}>
     */
    public function pages(): array
    {
        return [
            'home' => ['kind' => 'home', 'nav' => 'none', 'order' => 0, 'content' => ['en' => $this->homeEn(), 'es' => $this->homeEs()]],
            'about' => ['kind' => 'page', 'nav' => 'header', 'order' => 10, 'content' => ['en' => $this->aboutEn(), 'es' => null]],
            'the-books' => ['kind' => 'page', 'nav' => 'header', 'order' => 20, 'content' => ['en' => $this->booksEn(), 'es' => null]],
            'opportunity' => ['kind' => 'page', 'nav' => 'header', 'order' => 30, 'content' => ['en' => $this->opportunityEn(), 'es' => null]],
            'contact' => ['kind' => 'page', 'nav' => 'header', 'order' => 40, 'content' => ['en' => $this->contactEn(), 'es' => null]],
            'privacy' => $this->legal(10, 'Privacy Policy', 'How Charm Network Global collects, uses, and protects personal information.', $this->privacy()),
            'terms' => $this->legal(20, 'Terms of Use', 'The terms for using the Charm Network Global website and back office.', $this->terms()),
            'policies' => $this->legal(30, 'Policies & Procedures', 'The rules every Charm Network Global distributor agrees to follow.', $this->policies()),
            'refunds' => $this->legal(40, 'Refunds & Returns', 'How refunds and returns work for the Books Package and memberships.', $this->refunds()),
            'shipping' => $this->legal(50, 'Shipping Policy', 'How Books Package orders are printed and delivered.', $this->shipping()),
            'sms-terms' => $this->legal(60, 'SMS Terms', 'Text messages from Charm Network Global: what we send and how to stop them.', $this->sms()),
            'cookies' => $this->legal(70, 'Cookie Notice', 'The small files this website stores in your browser, and why.', $this->cookies()),
        ];
    }

    /**
     * @param  list<array{string, array<string, mixed>}>  $blocks
     * @return array<string, mixed>
     */
    private static function page(string $title, string $description, array $blocks): array
    {
        return [
            'title' => $title,
            'seo_title' => '',
            'seo_description' => $description,
            'blocks' => array_map(fn (array $b): array => ['id' => (string) Str::uuid(), 'type' => $b[0], 'data' => $b[1]], $blocks),
        ];
    }

    /** @return array{kind: string, nav: string, order: int, content: array<string, mixed>} */
    private function legal(int $order, string $title, string $description, string $html): array
    {
        return ['kind' => 'legal', 'nav' => 'footer', 'order' => $order, 'content' => ['en' => self::page($title, $description, [
            ['hero', ['eyebrow' => 'Legal', 'heading' => $title, 'text' => $description, 'style' => 'light']],
            ['legal', ['updated' => 'December 2026', 'html' => $html]],
        ]), 'es' => null]];
    }

    /** @return array<string, mixed> */
    private function homeEn(): array
    {
        return self::page('Charm Network Global', 'Charm Network Global brings together the Billy Isaac books and clothing collection with a community of independent distributors.', [
            ['hero', [
                'eyebrow' => 'Charm Network Global',
                'heading' => 'Ideas worth reading. Style worth wearing.',
                'text' => 'The Billy Isaac Books Package and clothing collection, shared person to person by a community of independent distributors.',
                'primary_label' => 'Become a member', 'primary_url' => '/join',
                'secondary_label' => 'Explore the Books', 'secondary_url' => '/the-books',
                'style' => 'dark',
            ]],
            ['features', [
                'heading' => 'Why people choose Charm Network Global',
                'intro' => 'A simple model built around real products and real relationships.',
                'items' => [
                    ['icon' => 'book', 'title' => 'A book that travels with you', 'text' => 'The Books Package is printed for you and delivered to your door, as a one-time purchase or on monthly auto-ship.'],
                    ['icon' => 'shirt', 'title' => 'The Billy Isaac collection', 'text' => 'Clothing designed with the same spirit, available through the official Billy Isaac store.'],
                    ['icon' => 'users', 'title' => 'A community behind you', 'text' => 'Training, events, and a team that helps you every step of the way, in English and Spanish.'],
                    ['icon' => 'shield', 'title' => 'Clear and fair', 'text' => 'Commissions come from product sales only, never from sign-ups. Every rule is written down.'],
                ],
            ]],
            ['books', [
                'heading' => 'What membership includes',
                'intro' => 'Clear prices, no surprises. Choose how you pay for your annual membership.',
            ]],
            ['image_text', [
                'eyebrow' => 'Billy Isaac',
                'heading' => 'Wear the message',
                'html' => '<p>The Billy Isaac clothing collection carries the same ideas as the books. Shop it through your sponsor\'s link so they are recognized for the sale.</p>',
                'side' => 'right',
                'button_label' => 'Shop the collection', 'button_url' => 'https://billyisaac.shop',
            ]],
            ['steps', [
                'heading' => 'How membership works',
                'intro' => 'Four steps from your first visit to sharing with others.',
                'items' => [
                    ['title' => 'Join', 'text' => 'Create your account under your sponsor and choose an annual plan.'],
                    ['title' => 'Get your book', 'text' => 'Start a Books Package. Monthly auto-ship keeps you active every 30 days.'],
                    ['title' => 'Share', 'text' => 'Get your own link to the books and the Billy Isaac collection.'],
                    ['title' => 'Earn on product sales', 'text' => 'Commissions come from product purchases only, never from sign-ups or fees.'],
                ],
            ]],
            ['faq', [
                'heading' => 'Questions people ask',
                'items' => [
                    ['question' => 'Do I need a sponsor to join?', 'answer' => 'No. If someone shared their link with you, you join on their team. Otherwise you join Charm Network Global directly.'],
                    ['question' => 'What is in the Books Package?', 'answer' => 'One book, printed and shipped to you. You can buy it once or receive it every month on auto-ship.'],
                    ['question' => 'Can I cancel auto-ship?', 'answer' => 'Yes. You can pause or cancel auto-ship at any time from your back office.'],
                    ['question' => 'How much can I earn?', 'answer' => 'Most members join to enjoy the products, and results vary widely. Read our Income Disclosure Statement for typical figures before you decide.'],
                    ['question' => 'Is there support in Spanish?', 'answer' => 'Yes. The website, back office, emails, and training are available in English and Spanish.'],
                ],
            ]],
            ['cta', [
                'heading' => 'Ready to begin?',
                'text' => 'Join in a few minutes. Before you decide, please read our Income Disclosure Statement.',
                'button_label' => 'Become a member', 'button_url' => '/join',
                'style' => 'crimson',
            ]],
        ]);
    }

    /** @return array<string, mixed> */
    private function homeEs(): array
    {
        return self::page('Charm Network Global', 'Charm Network Global une los libros y la colección de ropa Billy Isaac con una comunidad de distribuidores independientes.', [
            ['hero', [
                'eyebrow' => 'Charm Network Global',
                'heading' => 'Ideas que vale la pena leer. Estilo que vale la pena llevar.',
                'text' => 'El Paquete de Libros y la colección de ropa Billy Isaac, compartidos de persona a persona por una comunidad de distribuidores independientes.',
                'primary_label' => 'Hazte miembro', 'primary_url' => '/join',
                'secondary_label' => 'Conoce los libros', 'secondary_url' => '/the-books',
                'style' => 'dark',
            ]],
            ['features', [
                'heading' => 'Por qué eligen Charm Network Global',
                'intro' => 'Un modelo sencillo basado en productos reales y relaciones reales.',
                'items' => [
                    ['icon' => 'book', 'title' => 'Un libro que te acompaña', 'text' => 'El Paquete de Libros se imprime para ti y llega a tu puerta, como compra única o con envío automático mensual.'],
                    ['icon' => 'shirt', 'title' => 'La colección Billy Isaac', 'text' => 'Ropa diseñada con el mismo espíritu, disponible en la tienda oficial de Billy Isaac.'],
                    ['icon' => 'users', 'title' => 'Una comunidad que te apoya', 'text' => 'Capacitación, eventos y un equipo que te ayuda en cada paso, en inglés y en español.'],
                    ['icon' => 'shield', 'title' => 'Claro y justo', 'text' => 'Las comisiones provienen solo de la venta de productos, nunca de inscripciones. Todas las reglas están por escrito.'],
                ],
            ]],
            ['books', [
                'heading' => 'Qué incluye la membresía',
                'intro' => 'Precios claros, sin sorpresas. Elige cómo pagar tu membresía anual.',
            ]],
            ['image_text', [
                'eyebrow' => 'Billy Isaac',
                'heading' => 'Lleva el mensaje',
                'html' => '<p>La colección de ropa Billy Isaac transmite las mismas ideas que los libros. Compra con el enlace de tu patrocinador para que reciba el reconocimiento por la venta.</p>',
                'side' => 'right',
                'button_label' => 'Ver la colección', 'button_url' => 'https://billyisaac.shop',
            ]],
            ['steps', [
                'heading' => 'Cómo funciona la membresía',
                'intro' => 'Cuatro pasos desde tu primera visita hasta compartir con otros.',
                'items' => [
                    ['title' => 'Únete', 'text' => 'Crea tu cuenta con tu patrocinador y elige un plan anual.'],
                    ['title' => 'Recibe tu libro', 'text' => 'Empieza un Paquete de Libros. El envío automático mensual te mantiene activo cada 30 días.'],
                    ['title' => 'Comparte', 'text' => 'Obtén tu propio enlace a los libros y a la colección Billy Isaac.'],
                    ['title' => 'Gana con la venta de productos', 'text' => 'Las comisiones provienen solo de compras de productos, nunca de inscripciones ni cuotas.'],
                ],
            ]],
            ['faq', [
                'heading' => 'Preguntas frecuentes',
                'items' => [
                    ['question' => '¿Necesito un patrocinador para unirme?', 'answer' => 'No. Si alguien te compartió su enlace, te unes a su equipo. Si no, te unes directamente a Charm Network Global.'],
                    ['question' => '¿Qué incluye el Paquete de Libros?', 'answer' => 'Un libro, impreso y enviado a tu domicilio. Puedes comprarlo una vez o recibirlo cada mes con envío automático.'],
                    ['question' => '¿Puedo cancelar el envío automático?', 'answer' => 'Sí. Puedes pausarlo o cancelarlo en cualquier momento desde tu oficina virtual.'],
                    ['question' => '¿Cuánto puedo ganar?', 'answer' => 'La mayoría de los miembros se une para disfrutar de los productos y los resultados varían mucho. Lee nuestra Declaración de Ingresos antes de decidir.'],
                    ['question' => '¿Hay atención en español?', 'answer' => 'Sí. El sitio, la oficina virtual, los correos y la capacitación están en inglés y en español.'],
                ],
            ]],
            ['cta', [
                'heading' => '¿Listo para empezar?',
                'text' => 'Únete en pocos minutos. Antes de decidir, lee nuestra Declaración de Ingresos.',
                'button_label' => 'Hazte miembro', 'button_url' => '/join',
                'style' => 'crimson',
            ]],
        ]);
    }

    /** @return array<string, mixed> */
    private function aboutEn(): array
    {
        return self::page('About us', 'Who Charm Network Global is and what we stand for.', [
            ['hero', ['eyebrow' => 'About us', 'heading' => 'Built on ideas, shared through people', 'text' => 'Charm Network Global connects the Billy Isaac books and clothing with people who want to share them.', 'style' => 'light']],
            ['image_text', [
                'heading' => 'Our story',
                'html' => '<p>Charm Network Global was founded to bring the ideas in the Billy Isaac books to more people, through the people who already love them. Members enjoy the products and, if they choose, share them with friends, family, and their wider community.</p><p>Today, members across the United States and beyond read the books, wear the collection, and help others discover them, supported by training, events, and a team that answers in English and Spanish.</p>',
                'side' => 'left',
            ]],
            ['features', [
                'heading' => 'What we stand for',
                'items' => [
                    ['icon' => 'heart', 'title' => 'People first', 'text' => 'Relationships come before results. We support every member, whatever their goals.'],
                    ['icon' => 'shield', 'title' => 'Honesty', 'text' => 'No hype and no income promises. We publish how our compensation plan really works.'],
                    ['icon' => 'graduation', 'title' => 'Growth', 'text' => 'Training, mentoring, and events help members learn and improve.'],
                    ['icon' => 'globe', 'title' => 'Open to all', 'text' => 'English and Spanish, and a growing list of countries.'],
                ],
            ]],
            ['cta', ['heading' => 'Become part of the story', 'text' => 'Join Charm Network Global today.', 'button_label' => 'Join now', 'button_url' => '/join', 'style' => 'dark']],
        ]);
    }

    /** @return array<string, mixed> */
    private function booksEn(): array
    {
        return self::page('The Books', 'The Billy Isaac Books Package: what it is, how it is delivered, and how auto-ship works.', [
            ['hero', ['eyebrow' => 'The Books Package', 'heading' => 'One book. Delivered to you.', 'text' => 'Printed for you and shipped to your door, as a one-time purchase or every month on auto-ship.', 'primary_label' => 'Become a member', 'primary_url' => '/join', 'style' => 'dark']],
            ['books', ['heading' => 'Prices', 'intro' => 'The Books Package is available to members only, on this website.']],
            ['steps', [
                'heading' => 'How it reaches you',
                'items' => [
                    ['title' => 'You order', 'text' => 'Buy once or start monthly auto-ship from your back office.'],
                    ['title' => 'We print', 'text' => 'Your book is printed on demand by our printing partner.'],
                    ['title' => 'It ships', 'text' => 'You get tracking details by email as soon as it leaves the printer.'],
                ],
            ]],
            ['faq', [
                'heading' => 'About your book',
                'items' => [
                    ['question' => 'How long does delivery take?', 'answer' => 'Most orders are printed within a few working days and then shipped. See our Shipping Policy for details.'],
                    ['question' => 'Can I change my auto-ship date?', 'answer' => 'Your auto-ship follows your 30-day cycle. You can pause or cancel it from your back office.'],
                    ['question' => 'What if my book arrives damaged?', 'answer' => 'Contact support with a photo and we will send a replacement. See Refunds & Returns.'],
                ],
            ]],
        ]);
    }

    /** @return array<string, mixed> */
    private function opportunityEn(): array
    {
        return self::page('Opportunity', 'How the Charm Network Global opportunity works, honestly explained.', [
            ['hero', ['eyebrow' => 'The opportunity', 'heading' => 'Share what you enjoy', 'text' => 'Members can earn commissions when people buy products through them. Here is how it works, plainly.', 'style' => 'dark']],
            ['rich_text', [
                'heading' => 'How commissions work',
                'html' => '<p>Commissions are paid only on product sales: the Books Package and the Billy Isaac clothing collection. Nobody is paid for signing people up, and membership fees never pay commissions.</p><ul><li>Commissions are credited when a sale happens and released after a 13-day hold, which covers refunds.</li><li>Every member has a 30-day cycle. Staying active keeps your place in your team.</li><li>Every commission is recorded with the plan version and rule that produced it.</li></ul><p>Most people who join do so to enjoy the products, and many earn little or nothing. Before you decide, please read our <a href="/income-disclosure">Income Disclosure Statement</a>.</p>',
                'width' => 'narrow',
            ]],
            ['steps', [
                'heading' => 'Getting started',
                'items' => [
                    ['title' => 'Join', 'text' => 'Choose an annual plan and create your account.'],
                    ['title' => 'Learn', 'text' => 'Use the training academy and your sponsor\'s guidance.'],
                    ['title' => 'Share', 'text' => 'Use your personal link and website to share the products.'],
                ],
            ]],
            ['cta', ['heading' => 'Read before you join', 'text' => 'Our Income Disclosure Statement shows what members typically earn.', 'button_label' => 'Income Disclosure Statement', 'button_url' => '/income-disclosure', 'style' => 'light']],
        ]);
    }

    /** @return array<string, mixed> */
    private function contactEn(): array
    {
        return self::page('Contact', 'How to reach Charm Network Global.', [
            ['hero', ['eyebrow' => 'Contact', 'heading' => 'We are here to help', 'text' => 'Members get the fastest answers from the Help assistant and Support in the back office.', 'style' => 'light']],
            ['features', [
                'heading' => 'Ways to reach us',
                'items' => [
                    ['icon' => 'phone', 'title' => 'Phone', 'text' => '855-332-4276, Monday to Friday.'],
                    ['icon' => 'sparkles', 'title' => 'Help assistant', 'text' => 'Sign in and tap Help for instant answers about your account.'],
                    ['icon' => 'users', 'title' => 'Your sponsor', 'text' => 'Your sponsor and team are often the quickest help with getting started.'],
                ],
            ]],
        ]);
    }

    private function privacy(): string
    {
        return <<<'HTML'
<p>This Privacy Policy explains how Charm Network Global ("CNG", "we", "us") collects, uses, shares, and protects personal information when you visit our website, join as a member, or buy our products.</p>
<h2>Information we collect</h2>
<ul><li><strong>Account details:</strong> your name, email address, mobile phone number, mailing and shipping address, date of birth confirmation, and language preference.</li><li><strong>Order and payment details:</strong> the products you buy and your order history. Card details are handled by our payment processor; we keep only a token and the last four digits.</li><li><strong>Tax details:</strong> where required by law for members who receive commissions, such as the information on a W-9 form.</li><li><strong>Usage details:</strong> pages you visit, the device and browser you use, and your IP address, used to keep the service secure and working.</li></ul>
<h2>How we use it</h2>
<ul><li>To create and secure your account, including sending sign-in codes by text message.</li><li>To process orders, print and ship your books, and handle refunds.</li><li>To calculate and pay commissions and meet tax reporting duties.</li><li>To send account messages and, with your consent, marketing messages.</li><li>To prevent fraud and abuse and to comply with the law.</li></ul>
<h2>Who we share it with</h2>
<p>We share personal information only with service providers who help us run the platform (for example payment processing, printing and shipping, sales tax, text messages, and email), with your sponsor and upline to the extent the compensation plan requires, and where the law requires it. We do not sell your personal information.</p>
<h2>Your choices and rights</h2>
<p>You can see and update your details in your back office, download a copy of your data, and ask us to delete your account from Settings → Security &amp; privacy. Depending on where you live (for example California), you may have additional rights to know, correct, and delete personal information and to opt out of certain sharing. We will not discriminate against you for using these rights.</p>
<h2>How long we keep it</h2>
<p>We keep personal information for as long as your account is open and afterwards only as long as needed for legal, tax, and accounting purposes.</p>
<h2>Security</h2>
<p>We protect your account with two-step sign-in, encryption in transit and at rest, and strict staff access controls. No system is perfectly secure, so please keep your password private.</p>
<h2>Children</h2>
<p>Our services are for adults aged 18 and over. We do not knowingly collect information from children.</p>
<h2>Contact</h2>
<p>Questions about privacy? Contact us through Support in your back office or call 855-332-4276.</p>
HTML;
    }

    private function terms(): string
    {
        return <<<'HTML'
<p>These Terms of Use apply to your use of the Charm Network Global website and back office. By using them you agree to these terms.</p>
<h2>Accounts</h2>
<p>You must be at least 18 years old and give accurate information. You are responsible for keeping your password and sign-in codes private and for activity on your account.</p>
<h2>Purchases</h2>
<p>Prices are shown before you pay. Sales tax and shipping are added where they apply. Orders are subject to our Refunds &amp; Returns and Shipping policies.</p>
<h2>Distributors</h2>
<p>If you join as a distributor, the Distributor Agreement and the Policies &amp; Procedures also apply and take priority over these terms for your distributorship.</p>
<h2>Acceptable use</h2>
<p>Do not misuse the service: no attempts to access other accounts, interfere with the platform, copy content without permission, or make misleading claims about our products or earnings.</p>
<h2>Content and trademarks</h2>
<p>The website, the Billy Isaac and Charm Network Global names and logos, and all content are owned by CNG or its licensors. Members may use approved materials only as the Policies &amp; Procedures allow.</p>
<h2>Disclaimers and liability</h2>
<p>The service is provided "as is". To the extent the law allows, CNG is not liable for indirect or consequential losses. Nothing in these terms limits rights you have under consumer protection law.</p>
<h2>Changes</h2>
<p>We may update these terms. We will show the date of the latest version on this page and tell members about important changes.</p>
<h2>Governing law</h2>
<p>These terms are governed by the laws of the United States and of the state in which Charm Network Global is organised, unless the law of your place of residence requires otherwise.</p>
HTML;
    }

    private function policies(): string
    {
        return <<<'HTML'
<p>These Policies &amp; Procedures form part of every Distributor Agreement. They keep the business fair, honest, and compliant for everyone.</p>
<h2>Independent distributors</h2>
<p>Distributors are independent business owners, not employees of CNG. You are responsible for your own taxes, expenses, and compliance with local laws.</p>
<h2>Honest representations</h2>
<ul><li>Never make income, lifestyle, or guaranteed-earnings claims. Share the Income Disclosure Statement instead.</li><li>Never make health or other claims about products that CNG has not approved.</li><li>Always identify yourself as an independent distributor.</li></ul>
<h2>Sponsoring</h2>
<p>A new member joins under the sponsor whose link they used. Placement cannot be changed except as these policies allow. Paying someone to join, or joining on behalf of others, is not allowed.</p>
<h2>Compensation</h2>
<p>Commissions are paid only on product sales according to the compensation plan in force at the time of the sale. Commissions on refunded or charged-back orders are reversed.</p>
<h2>Activity and cycles</h2>
<p>Each member has a 30-day cycle. Members who do not stay active may lose their position as described in the compensation plan.</p>
<h2>Online and social media</h2>
<p>Use your personal link and the approved member website. Do not use CNG names or logos in domain names, paid ads, or social handles without written approval.</p>
<h2>Cancellation</h2>
<p>You may cancel your distributorship at any time from your back office or by contacting Support. Refunds follow the Refunds &amp; Returns policy and applicable law.</p>
<h2>Enforcement</h2>
<p>CNG may warn, suspend, or terminate distributors who break these policies. Every action is recorded and can be appealed through Support.</p>
HTML;
    }

    private function refunds(): string
    {
        return <<<'HTML'
<p>We want you to be happy with your purchase. This policy explains how refunds and returns work.</p>
<h2>Books Package</h2>
<ul><li>If your book arrives damaged or misprinted, contact Support within 30 days of delivery with a photo and we will send a replacement or a refund.</li><li>Unopened books may be returned within 30 days of delivery for a refund of the product price, less shipping.</li><li>You can cancel monthly auto-ship at any time before the next order is placed.</li></ul>
<h2>Annual membership</h2>
<p>New members may cancel within 3 business days of joining for a full refund, or within any longer period the law of their state or country gives them. After that, membership fees are refunded as set out in the Distributor Agreement.</p>
<h2>Billy Isaac clothing</h2>
<p>Clothing is sold by the Billy Isaac store, and its own return policy applies.</p>
<h2>How refunds are paid</h2>
<p>Refunds go back to the original payment method, usually within 5–10 business days. Any commissions paid on a refunded order are reversed.</p>
HTML;
    }

    private function shipping(): string
    {
        return <<<'HTML'
<p>Books Package orders are printed on demand by our printing partner and shipped to the address on your order.</p>
<h2>Processing and delivery</h2>
<ul><li>Most books are printed within a few business days.</li><li>Delivery times depend on the shipping method and destination; you get tracking details by email when your book ships.</li><li>Shipping prices are shown at checkout before you pay.</li></ul>
<h2>International orders</h2>
<p>Orders outside the United States may be subject to import duties and taxes charged by the destination country. These are paid by the recipient.</p>
<h2>Addresses</h2>
<p>Please check your shipping address carefully. If a parcel is returned because the address was wrong, we can ship it again for the cost of shipping.</p>
<h2>Lost parcels</h2>
<p>If tracking shows no progress for 10 business days, contact Support and we will investigate with the carrier.</p>
HTML;
    }

    private function sms(): string
    {
        return <<<'HTML'
<p>Charm Network Global sends text messages to the mobile number on your account.</p>
<h2>What we send</h2>
<ul><li><strong>Sign-in and security codes</strong>, needed to protect your account.</li><li><strong>Account alerts</strong> you choose in your notification settings, such as order and payout updates.</li><li><strong>Marketing messages</strong>, only if you have agreed to receive them.</li></ul>
<h2>Frequency and cost</h2>
<p>Message frequency varies. Message and data rates may apply.</p>
<h2>How to stop</h2>
<p>Reply STOP to any marketing message to stop marketing texts, or change your choices in your back office. Reply HELP for help. Security codes cannot be turned off while your account is open, because they protect it.</p>
<h2>Carriers</h2>
<p>Carriers are not liable for delayed or undelivered messages.</p>
<p>See our Privacy Policy for how we handle your phone number.</p>
HTML;
    }

    private function cookies(): string
    {
        return <<<'HTML'
<p>Cookies are small files a website stores in your browser. We keep them to a minimum.</p>
<h2>Cookies we use</h2>
<ul><li><strong>Essential cookies</strong> keep you signed in, protect forms against forgery, and remember your language. The site does not work without them.</li><li><strong>Sponsor cookie:</strong> when you open a member's personal link, we remember that member for 30 days so they are credited if you join.</li><li><strong>Trusted device:</strong> if you choose "Trust this device", a cookie skips the sign-in code on that device for 30 days.</li></ul>
<p>We do not use advertising cookies. If analytics are added in future, this notice will be updated first.</p>
<h2>Your choices</h2>
<p>You can delete cookies in your browser settings at any time. Blocking essential cookies will stop you from signing in.</p>
HTML;
    }
}
