<?php

namespace App\Bas;

/** Turns an API response's usage into dollars, at the list prices in config('bas.anthropic.models'). */
class Pricing
{
    public static function cost(array $usage, ?string $model = null): float
    {
        // A reply with Wikipedia lookups took several calls: each is priced on its own (long-context rates are per call).
        if (! empty($usage['ibid']['calls'])) {
            return array_sum(array_map(fn (array $u) => self::cost($u, $model), $usage['ibid']['calls']));
        }
        $models = config('bas.anthropic.models');
        $p = $model !== null && $model === config('bas.anthropic.find_model')
            ? config('bas.anthropic.find_prices')
            : ($models[$model ?? config('bas.anthropic.model')] ?? $models['claude-opus-5-5'])['prices'];
        $creation = $usage['cache_creation'] ?? null;
        $write1h = $creation['ephemeral_1h_input_tokens'] ?? ($usage['cache_creation_input_tokens'] ?? 0);
        $write5m = $creation['ephemeral_5m_input_tokens'] ?? 0;

        // Some models charge more for every token once the prompt is long.
        $prompt = ($usage['input_tokens'] ?? 0) + $write1h + $write5m + ($usage['cache_read_input_tokens'] ?? 0);
        $times = isset($p['long_context']) && $prompt > $p['long_context']['above'] ? $p['long_context']['times'] : 1;

        return $times * (
            ($usage['input_tokens'] ?? 0) * $p['input']
            + ($usage['output_tokens'] ?? 0) * $p['output']
            + $write1h * $p['cache_write_1h']
            + $write5m * $p['cache_write_5m']
            + ($usage['cache_read_input_tokens'] ?? 0) * $p['cache_read']
        ) / 1_000_000;
    }
}
