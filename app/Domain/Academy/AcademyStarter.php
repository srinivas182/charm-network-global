<?php

declare(strict_types=1);

namespace App\Domain\Academy;

use Illuminate\Support\Facades\DB;

/**
 * Starter courses so the Academy is useful on day one. The wording is a draft for CNG to approve
 * (TO BE CONFIRMED by CNG); staff can edit everything from A20. Installing twice changes nothing.
 */
final class AcademyStarter
{
    public function install(): void
    {
        DB::transaction(function (): void {
            foreach (self::courses() as $position => $c) {
                if (Course::query()->where('slug', $c['slug'])->exists()) {
                    continue;
                }
                $course = Course::create(['slug' => $c['slug'], 'title' => $c['title'], 'summary' => $c['summary'], 'path' => $c['path'],
                    'position' => $position + 1, 'status' => Course::PUBLISHED, 'required' => $c['required'], 'published_at' => now()]);
                foreach ($c['lessons'] as $i => $l) {
                    $course->lessons()->create(['position' => $i + 1, 'title' => $l['title'], 'body' => $l['body'], 'minutes' => $l['minutes'],
                        'video_url' => null, 'quiz' => $l['quiz'] ?? null]);
                }
                app(AcademyEditor::class)->check($course);
            }
        });
    }

    /** @return list<array{slug: string, path: string, required: bool, title: array<string, string>, summary: array<string, string>, lessons: list<array<string, mixed>>}> */
    public static function courses(): array
    {
        $q = fn (string $en, string $es, array $options, int $answer): array => ['q' => ['en' => $en, 'es' => $es],
            'options' => array_map(fn (array $o): array => ['en' => $o[0], 'es' => $o[1]], $options), 'answer' => $answer];

        return [
            [
                'slug' => 'first-7-days', 'path' => 'start', 'required' => false,
                'title' => ['en' => 'Your first 7 days', 'es' => 'Tus primeros 7 días'],
                'summary' => ['en' => 'Everything you need to get started: the products, how auto-ship works, how you earn, and your own website.',
                    'es' => 'Todo lo que necesitas para empezar: los productos, cómo funciona el envío automático, cómo ganas y tu propio sitio web.'],
                'lessons' => [
                    ['minutes' => 4, 'title' => ['en' => 'Welcome to Charm Network Global', 'es' => 'Bienvenido a Charm Network Global'],
                        'body' => ['en' => "Charm Network Global (CNG) sells two things: the Books Package and the Billy Isaac clothing collection.\n\n## Your back office\n- Dashboard: your cycle, your next steps, and your alerts.\n- My team: the people who joined with your link.\n- Wallet: what you have earned and when it is paid.\n\nTake your time with each lesson. You can come back at any point.",
                            'es' => "Charm Network Global (CNG) vende dos cosas: el paquete de libros y la colección de ropa Billy Isaac.\n\n## Tu oficina virtual\n- Inicio: tu ciclo, tus próximos pasos y tus alertas.\n- Mi equipo: las personas que se unieron con tu enlace.\n- Billetera: lo que has ganado y cuándo se paga.\n\nTómate tu tiempo con cada lección. Puedes volver cuando quieras."]],
                    ['minutes' => 5, 'title' => ['en' => 'The Books Package and auto-ship', 'es' => 'El paquete de libros y el envío automático'],
                        'body' => ['en' => "The Books Package is one book, printed and shipped to you. A Books purchase in each 30-day cycle keeps you active.\n\n## Auto-ship\n- Your card is charged once per cycle and the book ships automatically.\n- You get a reminder before each charge.\n- You can change the date, skip a cycle, or stop at any time from Books & auto-ship.",
                            'es' => "El paquete de libros es un libro, impreso y enviado a ti. Una compra de libros en cada ciclo de 30 días te mantiene activo.\n\n## Envío automático\n- Tu tarjeta se cobra una vez por ciclo y el libro se envía automáticamente.\n- Recibes un recordatorio antes de cada cobro.\n- Puedes cambiar la fecha, saltar un ciclo o detenerlo cuando quieras desde Libros y envío automático."],
                        'quiz' => [
                            $q('What keeps you active?', '¿Qué te mantiene activo?', [['A Books purchase in each 30-day cycle', 'Una compra de libros en cada ciclo de 30 días'], ['Signing up new members', 'Inscribir nuevos miembros'], ['Logging in every day', 'Entrar cada día']], 0),
                            $q('Can you stop auto-ship?', '¿Puedes detener el envío automático?', [['Yes, at any time', 'Sí, cuando quieras'], ['Only after a year', 'Solo después de un año']], 0),
                        ]],
                    ['minutes' => 6, 'title' => ['en' => 'How you earn', 'es' => 'Cómo ganas'],
                        'body' => ['en' => "Commissions come only from product purchases (Books and clothing) by people in your team. You never earn from someone joining or paying a membership fee.\n\nCommissions are held for 13 days in case of a refund, then released to your wallet.\n\n## Be realistic\nMost members earn little or nothing. The Income Disclosure Statement shows what members actually earned. Read it, and share it whenever earnings come up.",
                            'es' => "Las comisiones vienen solo de compras de productos (libros y ropa) de personas de tu equipo. Nunca ganas porque alguien se una o pague una membresía.\n\nLas comisiones se retienen 13 días por si hay un reembolso y luego pasan a tu billetera.\n\n## Sé realista\nLa mayoría de los miembros gana poco o nada. La Declaración de ingresos muestra lo que realmente ganaron. Léela y compártela siempre que se hable de ganancias."],
                        'quiz' => [
                            $q('Where do commissions come from?', '¿De dónde vienen las comisiones?', [['Product purchases only', 'Solo de compras de productos'], ['Membership fees paid by new members', 'De las membresías de nuevos miembros'], ['Both', 'De ambas']], 0),
                            $q('How long are commissions held before release?', '¿Cuánto tiempo se retienen las comisiones?', [['13 days', '13 días'], ['1 day', '1 día'], ['90 days', '90 días']], 0),
                            $q('What should you share when earnings come up?', '¿Qué debes compartir cuando se habla de ganancias?', [['The Income Disclosure Statement', 'La Declaración de ingresos'], ['Your best month', 'Tu mejor mes']], 0),
                        ]],
                    ['minutes' => 5, 'title' => ['en' => 'Your website and your link', 'es' => 'Tu sitio web y tu enlace'],
                        'body' => ['en' => "Under My website you can build a personal website in about two minutes. Pick a design, add a photo, and a few honest words about why you joined.\n\nYour personal link opens your website. Anyone who joins or shops through it is placed in your team.\n\n## Good first steps\n- Publish your website.\n- Share your link with three people you know well.\n- Answer questions that arrive under My website › Questions.",
                            'es' => "En Mi sitio web puedes crear un sitio personal en unos dos minutos. Elige un diseño, agrega una foto y unas palabras honestas sobre por qué te uniste.\n\nTu enlace personal abre tu sitio. Quien se una o compre a través de él queda en tu equipo.\n\n## Buenos primeros pasos\n- Publica tu sitio.\n- Comparte tu enlace con tres personas que conozcas bien.\n- Responde las preguntas que lleguen en Mi sitio web › Preguntas."]],
                ],
            ],
            [
                'slug' => 'sharing-honestly', 'path' => 'compliance', 'required' => true,
                'title' => ['en' => 'Sharing honestly', 'es' => 'Compartir con honestidad'],
                'summary' => ['en' => 'The rules that keep you, your team, and CNG safe when you talk about the products and the business.',
                    'es' => 'Las reglas que te protegen a ti, a tu equipo y a CNG al hablar de los productos y del negocio.'],
                'lessons' => [
                    ['minutes' => 6, 'title' => ['en' => 'No income promises', 'es' => 'Sin promesas de ingresos'],
                        'body' => ['en' => "Never tell people how much they will or could earn, and don't share your own income as an example. Pictures of cars, houses, or holidays send the same message, so avoid them too.\n\n## What you can say\n- Why you like the books and the clothing.\n- That most members earn little or nothing, and where to read the Income Disclosure Statement.\n- That commissions come only from product purchases.",
                            'es' => "Nunca digas a alguien cuánto ganará o podría ganar, ni uses tus propios ingresos como ejemplo. Las fotos de autos, casas o vacaciones dan el mismo mensaje, así que también evítalas.\n\n## Lo que sí puedes decir\n- Por qué te gustan los libros y la ropa.\n- Que la mayoría de los miembros gana poco o nada, y dónde leer la Declaración de ingresos.\n- Que las comisiones vienen solo de compras de productos."],
                        'quiz' => [
                            $q('A friend asks how much she could make. What do you say?', 'Una amiga pregunta cuánto podría ganar. ¿Qué dices?', [['Most members earn little or nothing. Here is the Income Disclosure Statement.', 'La mayoría gana poco o nada. Aquí está la Declaración de ingresos.'], ['Tell her about your best month', 'Le cuentas tu mejor mes'], ['Say it could replace her job', 'Le dices que podría reemplazar su trabajo']], 0),
                            $q('Is a photo of a new car with "thanks to CNG" acceptable?', '¿Es aceptable una foto de un auto nuevo con "gracias a CNG"?', [['No, it suggests income', 'No, sugiere ingresos'], ['Yes, if it is true', 'Sí, si es verdad']], 0),
                        ]],
                    ['minutes' => 4, 'title' => ['en' => 'Product claims', 'es' => 'Afirmaciones sobre productos'],
                        'body' => ['en' => "Talk about the books and the clothing as they are. Don't say they cure, treat, or prevent anything, and don't promise results.\n\nIf you are not sure whether something is allowed, ask Support before you post it.",
                            'es' => "Habla de los libros y la ropa tal como son. No digas que curan, tratan o previenen nada, y no prometas resultados.\n\nSi no estás seguro de si algo está permitido, pregunta a Soporte antes de publicarlo."],
                        'quiz' => [
                            $q('Which is fine to post?', '¿Qué está bien publicar?', [['"I love this month\'s book, it made me think."', '"Me encanta el libro de este mes, me hizo pensar."'], ['"This book cured my anxiety."', '"Este libro me curó la ansiedad."']], 0),
                        ]],
                    ['minutes' => 4, 'title' => ['en' => 'Respecting people\'s choices', 'es' => 'Respetar las decisiones de las personas'],
                        'body' => ['en' => "Only text or email people who agreed to hear from you. If someone says no or asks you to stop, stop.\n\nUse the platform's tools: they keep consent records for you and include the opt-out wording the law requires.",
                            'es' => "Solo envía mensajes o correos a quienes aceptaron recibirlos. Si alguien dice que no o te pide que pares, detente.\n\nUsa las herramientas de la plataforma: guardan el consentimiento por ti e incluyen el texto de baja que exige la ley."],
                        'quiz' => [
                            $q('Someone replies STOP. What next?', 'Alguien responde STOP. ¿Qué sigue?', [['Stop messaging them', 'Dejas de escribirle'], ['Message once more next week', 'Le escribes una vez más la próxima semana']], 0),
                        ]],
                ],
            ],
            [
                'slug' => 'clothing-ranks', 'path' => 'general', 'required' => false,
                'title' => ['en' => 'Clothing and CP ranks', 'es' => 'La ropa y los rangos CP'],
                'summary' => ['en' => 'How clothing orders are credited and how CP ranks work in each cycle.', 'es' => 'Cómo se acreditan los pedidos de ropa y cómo funcionan los rangos CP en cada ciclo.'],
                'lessons' => [
                    ['minutes' => 5, 'title' => ['en' => 'How clothing is credited', 'es' => 'Cómo se acredita la ropa'],
                        'body' => ['en' => "Clothing is sold on billyisaac.shop. Orders through your link, or checked out with your member email, are credited to you.\n\nYour CP rank is your own clothing spend in the current cycle, and it starts again at the next cycle.",
                            'es' => "La ropa se vende en billyisaac.shop. Los pedidos hechos con tu enlace, o con tu correo de miembro, se te acreditan.\n\nTu rango CP es tu propio gasto en ropa en el ciclo actual, y empieza de nuevo en el siguiente ciclo."],
                        'quiz' => [
                            $q('What sets your CP rank?', '¿Qué determina tu rango CP?', [['Your own clothing spend this cycle', 'Tu propio gasto en ropa este ciclo'], ['Your team size', 'El tamaño de tu equipo']], 0),
                        ]],
                ],
            ],
        ];
    }
}
