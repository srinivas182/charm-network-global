<?php

declare(strict_types=1);

namespace App\Domain\Help;

/**
 * Starter help center articles in English and Spanish. Wording TO BE CONFIRMED by CNG:
 * staff can edit every article on A23. Installing again never overwrites an edited article.
 */
final class HelpStarter
{
    public function install(): int
    {
        $added = 0;
        foreach (self::articles() as $i => $a) {
            if (HelpArticle::query()->where('slug', $a['slug'])->exists()) {
                continue;
            }
            HelpArticle::query()->create($a + ['sort' => $i, 'published' => true]);
            $added++;
        }

        return $added;
    }

    /** @return list<array{slug: string, topic: string, screen: string|null, title: array<string, string>, body: array<string, string>, keywords: array<string, list<string>>}> */
    public static function articles(): array
    {
        return [
            [
                'slug' => 'how-the-30-day-cycle-works', 'topic' => 'getting_started', 'screen' => 'dashboard',
                'title' => ['en' => 'How your 30-day cycle works', 'es' => 'Cómo funciona tu ciclo de 30 días'],
                'body' => [
                    'en' => "Every member has one 30-day cycle that starts on the day you joined and repeats from then on. To stay active and earn in a cycle, buy a Books Package in that cycle, by auto-ship or a one-time purchase.\n\nYour dashboard shows the day you are on and the date your cycle resets. Clothing purchases move your clothing rank during the cycle but never change your cycle dates.",
                    'es' => "Cada miembro tiene un ciclo de 30 días que empieza el día en que te uniste y se repite desde entonces. Para seguir activo y ganar en un ciclo, compra un Paquete de Libros en ese ciclo, con envío automático o una compra única.\n\nTu panel muestra en qué día estás y la fecha en que se reinicia tu ciclo. Las compras de ropa mueven tu rango de ropa durante el ciclo, pero nunca cambian las fechas de tu ciclo.",
                ],
                'keywords' => ['en' => ['cycle', 'reset', 'active', 'day', '30', 'stay active'], 'es' => ['ciclo', 'reinicia', 'activo', 'dia', '30']],
            ],
            [
                'slug' => 'dormant-and-restarting', 'topic' => 'getting_started', 'screen' => 'member.books',
                'title' => ['en' => 'What "dormant" means and how to restart', 'es' => 'Qué significa "inactivo" y cómo reactivarte'],
                'body' => [
                    'en' => "If a cycle ends without a Books purchase, your account becomes dormant. While dormant you do not earn commissions, and your place in the team is kept until your restart deadline, shown on your dashboard.\n\nTo restart, buy a Books Package before the deadline in Books & auto-ship.",
                    'es' => "Si un ciclo termina sin una compra de Libros, tu cuenta queda inactiva. Mientras estás inactivo no ganas comisiones, y tu lugar en el equipo se guarda hasta tu fecha límite de reactivación, que aparece en tu panel.\n\nPara reactivarte, compra un Paquete de Libros antes de la fecha límite en Libros y envío automático.",
                ],
                'keywords' => ['en' => ['dormant', 'inactive', 'restart', 'deadline', 'lost'], 'es' => ['inactivo', 'reactivar', 'fecha limite', 'perdi']],
            ],
            [
                'slug' => 'books-package-and-autoship', 'topic' => 'books', 'screen' => 'member.books',
                'title' => ['en' => 'The Books Package and auto-ship', 'es' => 'El Paquete de Libros y el envío automático'],
                'body' => [
                    'en' => "The Books Package is one printed book, shipped to you. With auto-ship it is charged and sent every cycle, so you never miss the purchase that keeps you active.\n\nIn Books & auto-ship you can change the charge date within the allowed window, skip a month, change the card or the address, or cancel. Skipping or canceling means you need a one-time purchase in that cycle to stay active.",
                    'es' => "El Paquete de Libros es un libro impreso que se te envía. Con el envío automático se cobra y se envía en cada ciclo, para que nunca te falte la compra que te mantiene activo.\n\nEn Libros y envío automático puedes cambiar la fecha de cobro dentro del plazo permitido, saltar un mes, cambiar la tarjeta o la dirección, o cancelar. Si saltas o cancelas, necesitas una compra única en ese ciclo para seguir activo.",
                ],
                'keywords' => ['en' => ['autoship', 'auto-ship', 'skip', 'cancel', 'card', 'address', 'charge date', 'book'], 'es' => ['envio automatico', 'saltar', 'cancelar', 'tarjeta', 'direccion', 'libro', 'cobro']],
            ],
            [
                'slug' => 'how-books-and-autoship-work', 'topic' => 'books', 'screen' => 'member.books',
                'title' => ['en' => 'How Books and auto-ship work', 'es' => 'Cómo funcionan los Libros y el envío automático'],
                'body' => [
                    'en' => "What you get: one Books Package, a printed book shipped to your address.\n\nWhen you are charged: a one-time purchase is charged once. Auto-ship charges the Books price plus shipping and any sales tax on day 1 of each 30-day cycle, to your saved card, until you cancel. We email you 3 days before every charge. If a charge is declined we try again 2 and 5 days later and tell you each time.\n\nWhat it unlocks: one Books purchase in a cycle, one-time or auto-ship, keeps you active for that cycle, earning Books commissions and open for clothing earnings. Auto-ship is optional: it simply places that purchase for you.\n\nHow to change it: in Books & auto-ship you can skip a month, move the date, change the card or address, or cancel online at any time. Canceling before a charge date stops that charge. When auto-ship starts we email you the terms to keep.",
                    'es' => "Qué recibes: un Paquete de Libros, un libro impreso enviado a tu dirección.\n\nCuándo se cobra: una compra única se cobra una vez. El envío automático cobra el precio de los Libros más el envío y el impuesto que corresponda el día 1 de cada ciclo de 30 días, a tu tarjeta guardada, hasta que lo canceles. Te enviamos un correo 3 días antes de cada cobro. Si un cobro es rechazado, lo intentamos de nuevo 2 y 5 días después y te avisamos cada vez.\n\nQué desbloquea: una compra de Libros en un ciclo, única o por envío automático, te mantiene activo en ese ciclo, ganando comisiones de Libros y con acceso a las ganancias de ropa. El envío automático es opcional: solo hace esa compra por ti.\n\nCómo cambiarlo: en Libros y envío automático puedes saltar un mes, mover la fecha, cambiar la tarjeta o la dirección, o cancelar en línea en cualquier momento. Si cancelas antes de una fecha de cobro, ese cobro no se hace. Cuando empieza el envío automático te enviamos los términos por correo para que los guardes.",
                ],
                'keywords' => ['en' => ['how', 'autoship', 'auto-ship', 'charged', 'when', 'renew', 'subscription', 'cancel', 'unlock', 'clothing'], 'es' => ['como', 'envio automatico', 'cobro', 'cuando', 'renovar', 'suscripcion', 'cancelar', 'ropa']],
            ],
            [
                'slug' => 'where-is-my-book', 'topic' => 'books', 'screen' => 'member.books',
                'title' => ['en' => 'Where is my book?', 'es' => '¿Dónde está mi libro?'],
                'body' => [
                    'en' => "Each book is printed to order by our print partner and then shipped. Books & auto-ship shows every order with its status: queued, printing, shipped (with a tracking link) or a problem. Printing usually takes a few working days before shipping.\n\nIf an order shows a problem or the tracking has not moved for a week, contact Support with the order number.",
                    'es' => "Cada libro se imprime bajo pedido con nuestro socio de impresión y luego se envía. Libros y envío automático muestra cada pedido con su estado: en cola, imprimiendo, enviado (con enlace de seguimiento) o un problema. La impresión suele tardar unos días hábiles antes del envío.\n\nSi un pedido muestra un problema o el seguimiento no avanza en una semana, contacta a Soporte con el número de pedido.",
                ],
                'keywords' => ['en' => ['where', 'order', 'tracking', 'shipped', 'shipping', 'delivery', 'arrive'], 'es' => ['donde', 'pedido', 'seguimiento', 'envio', 'llega', 'entrega']],
            ],
            [
                'slug' => 'when-commissions-are-paid', 'topic' => 'money', 'screen' => 'member.wallet',
                'title' => ['en' => 'When are commissions paid?', 'es' => '¿Cuándo se pagan las comisiones?'],
                'body' => [
                    'en' => "Commissions are credited when the purchase is made and held for 13 days, in case the order is refunded. After 13 days they are released to your wallet.\n\nReleased money is paid out in the next payout batch once your payout checklist in Wallet & payouts is complete.",
                    'es' => "Las comisiones se acreditan cuando se hace la compra y se retienen 13 días por si el pedido se reembolsa. Pasados los 13 días se liberan a tu billetera.\n\nEl dinero liberado se paga en el siguiente lote de pagos cuando tu lista de pagos en Billetera y pagos está completa.",
                ],
                'keywords' => ['en' => ['paid', 'payout', 'hold', 'held', '13', 'release', 'wallet', 'when'], 'es' => ['pago', 'pagan', 'retenida', '13', 'liberan', 'billetera', 'cuando']],
            ],
            [
                'slug' => 'why-cant-i-be-paid', 'topic' => 'money', 'screen' => 'member.wallet',
                'title' => ['en' => 'Why can\'t I be paid yet?', 'es' => '¿Por qué todavía no puedo cobrar?'],
                'body' => [
                    'en' => "Before the first payout we need: a linked payout account, an approved tax form (W-9 in the US, W-8BEN outside), and an approved ID check. A negative balance after a refund also pauses payouts until it is covered by new commissions.\n\nWallet & payouts lists exactly what is missing for you.",
                    'es' => "Antes del primer pago necesitamos: una cuenta de pagos vinculada, un formulario fiscal aprobado (W-9 en EE. UU., W-8BEN fuera) y una verificación de identidad aprobada. Un saldo negativo tras un reembolso también pausa los pagos hasta que lo cubran nuevas comisiones.\n\nBilletera y pagos muestra exactamente lo que te falta.",
                ],
                'keywords' => ['en' => ['cant be paid', 'payout', 'w-9', 'w9', 'w-8ben', 'id check', 'kyc', 'payout account', 'negative'], 'es' => ['no puedo cobrar', 'w-9', 'w-8ben', 'identidad', 'cuenta de pagos', 'negativo']],
            ],
            [
                'slug' => 'why-this-commission-amount', 'topic' => 'money', 'screen' => 'member.commissions',
                'title' => ['en' => 'Why is a commission this amount, or not paid?', 'es' => '¿Por qué una comisión tiene este importe o no se pagó?'],
                'body' => [
                    'en' => 'Commission history shows the rule behind every line. Select a line to see "Why this amount?": the level, the purchase it came from, any adjustment on levels 2 to 5 for the cycle, or why it was not paid (for example, the member was dormant so the level rolled up, or the order was refunded).',
                    'es' => 'El historial de comisiones muestra la regla detrás de cada línea. Selecciona una línea para ver "¿Por qué este importe?": el nivel, la compra de la que viene, cualquier ajuste en los niveles 2 a 5 del ciclo, o por qué no se pagó (por ejemplo, el miembro estaba inactivo y el nivel subió, o el pedido se reembolsó).',
                ],
                'keywords' => ['en' => ['amount', 'not paid', 'why', 'rolled up', 'deflation', 'level', 'commission'], 'es' => ['importe', 'no se pago', 'por que', 'nivel', 'comision', 'ajuste']],
            ],
            [
                'slug' => 'tax-forms-and-1099', 'topic' => 'money', 'screen' => 'kyc-tax',
                'title' => ['en' => 'Tax forms and the 1099-NEC', 'es' => 'Formularios fiscales y el 1099-NEC'],
                'body' => [
                    'en' => 'US members submit a W-9; members outside the US submit a W-8BEN, in KYC & tax forms. If you are paid $600 or more in a year in the US, CNG sends you a 1099-NEC each January. Your monthly commission statement is for your records and is not a tax form. For tax advice, speak to a tax professional.',
                    'es' => 'Los miembros de EE. UU. envían un W-9; los de fuera de EE. UU. envían un W-8BEN, en KYC y formularios fiscales. Si en EE. UU. recibes $600 o más en un año, CNG te envía un 1099-NEC cada enero. Tu estado de comisiones mensual es para tus registros y no es un formulario fiscal. Para asesoría fiscal, habla con un profesional.',
                ],
                'keywords' => ['en' => ['tax', '1099', 'w-9', 'w9', 'w-8ben', 'statement'], 'es' => ['impuesto', 'fiscal', '1099', 'w-9', 'w-8ben']],
            ],
            [
                'slug' => 'clothing-and-cp-rank', 'topic' => 'books', 'screen' => 'dashboard',
                'title' => ['en' => 'Billy Isaac clothing and your clothing rank', 'es' => 'La ropa Billy Isaac y tu rango de ropa'],
                'body' => [
                    'en' => 'Billy Isaac clothing is sold on the clothing store through your personal link. Your own clothing purchases in a cycle set your clothing rank (CP) for that cycle; your dashboard shows how much more reaches the next rank. Members with a Books purchase in the cycle (one-time or auto-ship) can take part in the clothing side of the plan, and every member earns a month-end retail bonus on customer orders through their link.',
                    'es' => 'La ropa Billy Isaac se vende en la tienda de ropa a través de tu enlace personal. Tus propias compras de ropa en un ciclo fijan tu rango de ropa (CP) en ese ciclo; tu panel muestra cuánto falta para el siguiente rango. Los miembros con una compra de Libros en el ciclo (única o por envío automático) pueden participar en la parte de ropa del plan, y todos los miembros ganan un bono minorista de fin de mes por los pedidos de clientes hechos con su enlace.',
                ],
                'keywords' => ['en' => ['clothing', 'cp', 'rank', 'shop', 'billy isaac', 'shirt'], 'es' => ['ropa', 'cp', 'rango', 'tienda', 'billy isaac']],
            ],
            [
                'slug' => 'sharing-your-link', 'topic' => 'team', 'screen' => 'member.share',
                'title' => ['en' => 'Sharing your link', 'es' => 'Compartir tu enlace'],
                'body' => [
                    'en' => 'Your personal link (and QR code) in Share your link brings people to your page, where they can join with you as their sponsor or shop the clothing. Share honestly: talk about the books, the clothing, and the community. Do not promise income or results; the Income Disclosure Statement shows what members actually earned.',
                    'es' => 'Tu enlace personal (y código QR) en Comparte tu enlace lleva a las personas a tu página, donde pueden unirse contigo como patrocinador o comprar la ropa. Comparte con honestidad: habla de los libros, la ropa y la comunidad. No prometas ingresos ni resultados; la Declaración de Ingresos muestra lo que los miembros realmente ganaron.',
                ],
                'keywords' => ['en' => ['share', 'link', 'qr', 'invite', 'sponsor', 'recruit'], 'es' => ['compartir', 'enlace', 'qr', 'invitar', 'patrocinador']],
            ],
            [
                'slug' => 'your-team-and-levels', 'topic' => 'team', 'screen' => 'member.team',
                'title' => ['en' => 'Your team and the 5 levels', 'es' => 'Tu equipo y los 5 niveles'],
                'body' => [
                    'en' => 'My team shows the people you enrolled and their teams, five levels deep, with who is active and who is dormant. Team follow-ups and Team health suggest who could use a hand. Contact details stay private: send a note from the platform instead.',
                    'es' => 'Mi equipo muestra a las personas que inscribiste y sus equipos, hasta cinco niveles, con quién está activo y quién inactivo. Seguimiento del equipo y Salud del equipo sugieren a quién ayudar. Los datos de contacto son privados: envía una nota desde la plataforma.',
                ],
                'keywords' => ['en' => ['team', 'level', 'downline', 'enrolled', 'genealogy'], 'es' => ['equipo', 'nivel', 'inscribi', 'red']],
            ],
            [
                'slug' => 'your-website', 'topic' => 'team', 'screen' => 'member.website',
                'title' => ['en' => 'Building your own website', 'es' => 'Crear tu propio sitio web'],
                'body' => [
                    'en' => 'My website lets you build a professional page in a few minutes: choose a design, add your photo and your story, and publish. CNG checks the wording before it goes live, so it stays clear of income or health claims.',
                    'es' => 'Mi sitio web te permite crear una página profesional en minutos: elige un diseño, añade tu foto y tu historia, y publica. CNG revisa el texto antes de publicarlo para evitar promesas de ingresos o de salud.',
                ],
                'keywords' => ['en' => ['website', 'site', 'page', 'builder', 'photo'], 'es' => ['sitio', 'web', 'pagina', 'foto']],
            ],
            [
                'slug' => 'annual-membership', 'topic' => 'account', 'screen' => 'member.annual-fee',
                'title' => ['en' => 'The annual membership', 'es' => 'La membresía anual'],
                'body' => [
                    'en' => 'Membership is yearly. You can pay once, or a joining payment plus monthly installments. Annual fee shows your plan, what is paid, and when the next renewal is due. Membership fees never pay commissions to anyone.',
                    'es' => 'La membresía es anual. Puedes pagar una vez, o un pago inicial más cuotas mensuales. Cuota anual muestra tu plan, lo pagado y cuándo vence la próxima renovación. Las cuotas de membresía nunca pagan comisiones a nadie.',
                ],
                'keywords' => ['en' => ['annual', 'membership', 'fee', 'renewal', 'instalment', 'installment'], 'es' => ['anual', 'membresia', 'cuota', 'renovacion']],
            ],
            [
                'slug' => 'privacy-data-and-messages', 'topic' => 'account', 'screen' => 'security',
                'title' => ['en' => 'Your data, sign-in codes, and marketing messages', 'es' => 'Tus datos, códigos de acceso y mensajes de marketing'],
                'body' => [
                    'en' => 'Security & privacy is where you change your password, see where you are signed in, and turn marketing emails and texts on or off (or reply STOP). Sign-in codes are not marketing and still arrive. You can also download a copy of your data at once, or ask for it to be deleted; deletions are answered within 45 days.',
                    'es' => 'Seguridad y privacidad es donde cambias tu contraseña, ves dónde tienes la sesión abierta y activas o desactivas los correos y textos de marketing (o respondes STOP). Los códigos de acceso no son marketing y siguen llegando. También puedes descargar una copia de tus datos al instante o pedir que se eliminen; las eliminaciones se responden en 45 días.',
                ],
                'keywords' => ['en' => ['password', 'privacy', 'data', 'delete', 'stop', 'texts', 'emails', 'sign-in code', 'marketing'], 'es' => ['contrasena', 'privacidad', 'datos', 'eliminar', 'stop', 'mensajes', 'codigo']],
            ],
        ];
    }
}
