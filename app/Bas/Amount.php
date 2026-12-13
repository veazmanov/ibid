<?php

namespace App\Bas;

/**
 * Sizes and costs as readers see them: words and euros. Anthropic counts and
 * bills in tokens and dollars, which only the admin's usage page shows.
 */
class Amount
{
    /** Dollars in euros, at the fixed rate in config('bas.usd_per_eur'). */
    public static function inEuros(float $usd): float
    {
        return $usd / config('bas.usd_per_eur');
    }

    /** "€0.46" */
    public static function eur(float $usd): string
    {
        return '€'.number_format(self::inEuros($usd), 2);
    }

    /** "about €0.07"; "under €0.01" for less than a cent. (app.js has the same rule.) */
    public static function about(float $usd): string
    {
        return self::inEuros($usd) < 0.01 ? 'under €0.01' : 'about '.self::eur($usd);
    }

    /** "5,200 words": two significant figures. */
    public static function words(int $n): string
    {
        $step = 10 ** max(0, (int) floor(log10(max(1, $n))) - 1);

        return number_format(round($n / $step) * $step).($n === 1 ? ' word' : ' words');
    }

    public static function count(string $text): int
    {
        return (int) preg_match_all('/\S*[\pL\pN]\S*/u', $text);
    }
}
