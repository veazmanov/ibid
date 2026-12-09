<?php

namespace App\Bas;

/**
 * A rough estimate of what a reply took in a data centre: energy, CO2 and
 * cooling water. No lab publishes per-token figures for its own models, so
 * this is an order-of-magnitude estimate, explained on the About page:
 *
 * - Energy per output token: published estimates for large models run from
 *   about 0.0001 to 0.002 Wh; we use 0.0005 Wh (config bas.footprint).
 * - Input tokens cost less compute than output tokens. As a proxy we weigh
 *   each kind of token by its list price relative to output (new input 1/5,
 *   a cache read 1/100, a cache write 1/4 to 1/2.5 of an output token).
 * - CO2 at an average grid intensity, and water at Google's published ratio
 *   for its Gemini prompts (0.26 mL per 0.24 Wh).
 */
class Footprint
{
    /** @return array{wh: float, low: float, high: float, co2_g: float, water_ml: float, output_equiv: float} */
    public static function of(array $usage, ?string $model = null): array
    {
        $models = config('bas.anthropic.models');
        $p = $model !== null && $model === config('bas.anthropic.find_model')
            ? config('bas.anthropic.find_prices')
            : ($models[$model ?? config('bas.anthropic.model')] ?? reset($models))['prices'];
        $creation = $usage['cache_creation'] ?? null;
        $write1h = $creation['ephemeral_1h_input_tokens'] ?? ($usage['cache_creation_input_tokens'] ?? 0);
        $write5m = $creation['ephemeral_5m_input_tokens'] ?? 0;

        $equiv = ($usage['output_tokens'] ?? 0)
            + (($usage['input_tokens'] ?? 0) * $p['input']
                + $write1h * $p['cache_write_1h']
                + $write5m * $p['cache_write_5m']
                + ($usage['cache_read_input_tokens'] ?? 0) * $p['cache_read']) / $p['output'];

        $f = config('bas.footprint');
        $wh = $equiv * $f['wh_per_output_token'];

        return [
            'wh' => $wh,
            'low' => $equiv * $f['wh_per_output_token_low'],
            'high' => $equiv * $f['wh_per_output_token_high'],
            'co2_g' => $wh * $f['co2_g_per_wh'],
            'water_ml' => $wh * $f['water_ml_per_wh'],
            'output_equiv' => $equiv,
        ];
    }

    /** "0.42 Wh", "3.1 Wh", "0.012 Wh" */
    public static function wh(float $wh): string
    {
        // Two significant figures: it is an estimate.
        return ($wh >= 10 ? number_format($wh, 0) : ($wh >= 1 ? number_format($wh, 1) : (string) round($wh, 1 - (int) floor(log10(max($wh, 1e-9)))))).' Wh';
    }
}
