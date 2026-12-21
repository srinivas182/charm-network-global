<?php

declare(strict_types=1);

namespace App\Domain\Sites;

/**
 * Finds wording that regulators treat as risky in direct selling: income and lifestyle claims,
 * health claims and guarantees (English and Spanish). Since Sprint 24a a match blocks the publish
 * and tells the member exactly what to change (`explain`).
 */
final class ClaimChecker
{
    /** @var array<string, list<string>> category => regular expressions (case-insensitive, unicode) */
    private const PATTERNS = [
        'income' => [
            '\$\s?\d[\d,.]*\s?k?\s*(?:\/|per|a|an|every)\s*(?:month|mo|week|wk|year|yr|day|hour)',
            '\b\d[\d,.]*\s?k\s*(?:\/|per|a)\s*(?:month|week|year)',
            '\bsix[- ]figures?\b', '\bseven[- ]figures?\b', '\bfinancial(?:ly)? (?:freedom|free|independen\w*)\b', '\bpassive income\b',
            '\bresidual income\b', '\bquit(?:ting)? (?:my|your|their|his|her) (?:job|9[- ]to[- ]5)\b', '\breplac(?:e|ed|ing) (?:my|your|their|his|her) (?:\w+ )?(?:income|salary|paycheck)\b',
            '\bget rich\b', '\bmake (?:real |serious |extra |easy )?money\b', '\bearn (?:up to )?\$', '\bunlimited (?:income|earnings|earning potential)\b',
            '\bfull[- ]time income\b', '\bretire (?:early|young)\b', '\bdebt[- ]free\b', '\bwork from (?:the )?beach\b',
            '\bingresos? (?:pasivos?|residual(?:es)?|ilimitados?)\b', '\blibertad financiera\b', '\bgana(?:r)? dinero\b', '\bdeja(?:r)? tu trabajo\b', '\b(?:dej[eé]|renunci[eé] a) mi trabajo\b', '\breemplac[eé] mis ingresos\b',
        ],
        'lifestyle' => [
            '\bdream (?:car|house|home|life|vacation)\b', '\bluxury (?:car|cars|lifestyle|vacations?|trips?)\b', '\bfree car\b', '\bbonus car\b',
            '\bfire (?:my|your) boss\b', '\bnever work again\b', '\bbe your own boss\b', '\blamborghini\b|\blambo\b', '\bmansion\b', '\bpaid vacations?\b',
            '\bvida de lujo\b', '\bsé tu propio jefe\b',
        ],
        'health' => [
            '\bcures?\b|\bcured\b', '\bheals?\b|\bhealed\b', '\btreats? (?:disease|illness|cancer|anxiety|depression)\b', '\bcancer\b', '\bdiabetes\b',
            '\blose weight\b|\bweight loss\b', '\bfda[- ]approved\b', '\bmiracle\b', '\bclinically proven\b', '\bcura(?:r)?\b', '\bbajar de peso\b',
        ],
        'guarantee' => [
            '\bguarantee(?:d|s)?\b', '\brisk[- ]free\b', '\bno risk\b', "\\bcan'?t lose\\b", '\bgarantizad[oa]s?\b', '\bsin riesgo\b',
        ],
    ];

    public const LABELS = [
        'income' => 'Income or earnings claim',
        'lifestyle' => 'Lifestyle claim',
        'health' => 'Health claim',
        'guarantee' => 'Guarantee',
    ];

    /** Why each kind of wording is not allowed, said to the member. */
    public const REASONS = [
        'income' => 'income promises are not allowed',
        'lifestyle' => 'lifestyle promises are not allowed',
        'health' => 'health claims are not allowed',
        'guarantee' => 'guarantees are not allowed',
    ];

    /**
     * One plain sentence per flag, e.g. Remove “quit your job”: income promises are not allowed.
     *
     * @param  list<array{field: string, category: string, phrase: string}>  $flags
     * @return list<string>
     */
    public static function explain(array $flags): array
    {
        $lines = [];
        foreach ($flags as $f) {
            $line = __('Remove “:phrase”: :reason.', ['phrase' => $f['phrase'], 'reason' => __(self::REASONS[$f['category']] ?? 'this wording is not allowed')]);
            $lines[] = is_string($line) ? $line : $f['phrase'];
        }

        return array_values(array_unique($lines));
    }

    /**
     * @param  array<string, string>  $texts  field => text
     * @return list<array{field: string, category: string, phrase: string}>
     */
    public function check(array $texts): array
    {
        $flags = [];

        foreach ($texts as $field => $text) {
            foreach (self::PATTERNS as $category => $patterns) {
                foreach ($patterns as $pattern) {
                    if (preg_match('~'.$pattern.'~iu', $text, $m) === 1) {
                        $flags[] = ['field' => $field, 'category' => $category, 'phrase' => mb_substr($m[0], 0, 60)];
                    }
                }
            }
        }

        return $flags;
    }
}
