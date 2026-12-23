<?php

declare(strict_types=1);

namespace App\Http\Presenters;

use App\Domain\CompPlan\CompPlanRepository;
use App\Domain\Members\Member;
use App\Domain\Sites\SiteBanners;
use App\Domain\Sites\SiteContent;
use App\Domain\Sites\SiteLibrary;
use App\Support\Money\Money;

/** Props for the website renderer, used by the public page, the builder preview and staff review. */
final class SitePresenter
{
    private const FAQ_ES = [
        'what_is_cng' => ['q' => '¿Qué es Charm Network Global?', 'a' => 'Una empresa que vende libros y la colección de ropa Billy Isaac a través de distribuidores independientes como yo.'],
        'books_price' => ['q' => '¿Cuánto cuesta el paquete de libros?', 'a' => ':books_price por un libro, con envío automático mensual o compra única, más envío.'],
        'cancel' => ['q' => '¿Puedo cancelar?', 'a' => 'Sí. Puedes cancelar dentro de 3 días hábiles con reembolso total y detener el envío automático cuando quieras desde tu oficina virtual.'],
        'income' => ['q' => '¿Cuánto ganan los distribuidores?', 'a' => 'La mayoría de los miembros gana poco o nada. Lee la Declaración de ingresos para ver lo que realmente ganaron.'],
        'clothing_credit' => ['q' => 'Si compro ropa, ¿quién recibe el crédito?', 'a' => 'Los pedidos hechos con mi enlace se me acreditan como tu distribuidor. Pagas el mismo precio.'],
        'who_can_join' => ['q' => '¿Quién puede unirse?', 'a' => 'Cualquier persona de 18 años o más puede unirse como distribuidor independiente.'],
    ];

    public function __construct(private readonly CompPlanRepository $plans) {}

    /**
     * @param  array<string, mixed>  $content
     * @return array<string, mixed>
     */
    public function props(Member $member, array $content, ?string $photoUrl, string $mode = 'live'): array
    {
        $member->loadMissing('user:id,name');
        $prices = $this->plans->current()->publicPrices();
        $booksPrice = Money::cents($prices['books_cents'])->format();
        $faq = $content['language'] === 'es' ? self::FAQ_ES : SiteLibrary::FAQ;

        return [
            'site' => SiteContent::complete($content),
            'mode' => $mode, // live, preview, review
            'member' => ['id' => $member->id, 'name' => $member->user->name, 'firstName' => explode(' ', $member->user->name)[0], 'photo' => $photoUrl],
            'links' => [
                'join' => '/join',
                'books' => '/join',
                'shop' => rtrim((string) config('cng.shop_url'), '/').'/?ref='.$member->linkSlug(),
                'disclosure' => '/income-disclosure',
                'ask' => route('site.ask', $member),
            ],
            'prices' => ['books' => $booksPrice, 'shippingUs' => Money::cents($prices['shipping_us_cents'])->format()],
            'faq' => array_map(fn (array $f): array => ['q' => $f['q'], 'a' => str_replace(':books_price', $booksPrice, $f['a'])], $faq),
            // Sprint 25g · CNG-approved banners showing today, in the site's language.
            'banners' => app(SiteBanners::class)->showing((string) $content['language']),
        ];
    }
}
