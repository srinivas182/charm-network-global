<?php

declare(strict_types=1);

namespace App\Domain\Help;

/**
 * Recognises questions about the member's own account (English and Spanish), so they are
 * answered from their records rather than guessed. Order matters: the first match wins.
 */
final class HelpIntents
{
    /** Questions asking what someone will or could earn. These are never answered with a figure. */
    public const EARNINGS = 'earnings_prediction';

    private const PATTERNS = [
        self::EARNINGS => [
            '/\bhow much (money )?(can|could|will|would|do|might) (i|you|we|people|members?) (make|earn|get)\b/',
            '/\b(can|could|will|would) (i|you) (make|earn|get) (rich|money|a living|\$|\d)/',
            '/\b(average|typical|expected|potential) (income|earnings|pay)\b/',
            '/\bearn(ings)? potential\b/', '/\bquit my job\b/', '/\bget rich\b/', '/\bpassive income\b/',
            '/\bcuanto (dinero )?(puedo|podria|voy a|podre|se puede) (ganar|cobrar)\b/', '/\b(ingresos?|ganancias?) (promedio|esperad[oa]s?|potencial(es)?)\b/',
            '/\bhacerme rico\b/', '/\bdejar mi trabajo\b/',
        ],
        'dormant' => ['/\bdormant\b/', '/\binactiv[eo]\b/', '/\brestart\b/', '/\breactiv/'],
        'money' => [
            '/\b(on )?hold\b/', '/\bheld\b/', '/\b13[ -]?days?\b/', '/\breleased?\b/', '/\bpaid\b/', '/\bpayouts?\b/', '/\bwallet\b/', '/\bget paid\b/',
            '/\bretenid/', '/\b13 dias\b/', '/\bpag(ar|ara|aran|aron|an)\b/', '/\bcomisiones\b/', '/\bliberad/', '/\bcobr(o|ar)\b/', '/\bpagos?\b/', '/\bbilletera\b/', '/\bmi dinero\b/', '/\bmy money\b/',
        ],
        'order' => ['/\bwhere\b.*\b(book|order|package)\b/', '/\btrack(ing)?\b/', '/\bshipped\b/', '/\bmy order\b/', '/\bdonde\b.*\b(libro|pedido|paquete)\b/', '/\bseguimiento\b/', '/\bmi pedido\b/', '/\bmi libro\b/'],
        'autoship' => ['/\bauto[ -]?ship\b/', '/\bnext charge\b/', '/\bcharged\b/', '/\bskip\b/', '/\benvio automatico\b/', '/\bproximo cobro\b/', '/\bsaltar\b/'],
        'rank' => ['/\bcp ?\d?\b/', '/\brank\b/', '/\brango\b/'],
        'cycle' => ['/\bcycle\b/', '/\breset/', '/\bstay active\b/', '/\bam i active\b/', '/\bciclo\b/', '/\breinici/', '/\bactivo\b/'],
    ];

    public function detect(string $question): ?string
    {
        $text = HelpText::normal($question);

        foreach (self::PATTERNS as $intent => $patterns) {
            foreach ($patterns as $pattern) {
                if (preg_match($pattern, $text) === 1) {
                    return $intent;
                }
            }
        }

        return null;
    }
}
