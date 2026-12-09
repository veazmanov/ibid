{{-- What this reply used, from the API's usage report, and a rough data-centre footprint (App\Bas\Footprint; method on the About page). Quiet until opened. --}}
@php($u = $turn->usage ?? null)
@if (is_array($u) && isset($u['output_tokens']))
    @php($meta = $u['ibid'] ?? [])
    @php($fp = \App\Bas\Footprint::of($u, $meta['model'] ?? ($turn->find ? config('bas.anthropic.find_model') : $discussion->modelId())))
    @php($out = (int) $u['output_tokens'])
    @php($thinking = (int) ($u['output_tokens_details']['thinking_tokens'] ?? 0))
    @php($reply = max(0, $out - $thinking))
    @php($creation = $u['cache_creation'] ?? [])
    @php($written = (int) (($creation['ephemeral_1h_input_tokens'] ?? 0) + ($creation['ephemeral_5m_input_tokens'] ?? 0)) ?: (int) ($u['cache_creation_input_tokens'] ?? 0))
    @php($read = (int) ($u['cache_read_input_tokens'] ?? 0))
    @php($fresh = (int) ($u['input_tokens'] ?? 0))
    @php($fmt = fn ($n) => number_format($n))
    @php($wh = \App\Bas\Footprint::wh(...))
    @php($cost = $turn->cost_usd !== null ? '$'.number_format($turn->cost_usd, $turn->cost_usd < 0.01 ? 4 : 3) : null)
    @php($led = $fp['wh'] / 10 * 60)
    <details class="bas-spent">
        <summary>{{ $fmt($out) }} tokens out · ≈ {{ $wh($fp['wh']) }}</summary>
        <dl>
            <dt>Written</dt>
            <dd>{{ $fmt($out) }} output tokens{{ isset($meta['max_tokens']) ? ' (the cap is '.$fmt($meta['max_tokens']).')' : '' }}.
                @if ($thinking) {{ $fmt($thinking) }} of them ({{ round(100 * $thinking / max(1, $out)) }}%) were thinking: reasoning before the reply, never shown but billed and computed like the rest. @endif
                The reply itself was {{ $fmt($reply) }} tokens of JSON{{ isset($meta['visible_chars']) ? ', of which about '.round(100 * $meta['visible_chars'] / max(1, $meta['text_chars'])).'% is the text you see; the rest is field names, page labels and highlights' : '' }}.</dd>
            <dt>Read</dt>
            <dd>{{ $fmt($fresh + $written + $read) }} input tokens: {{ $fmt($read) }} re-read from the cache (cheap), {{ $fmt($written) }} written to it, {{ $fmt($fresh) }} new. The whole reading is sent with every question; the cache is why later questions cost less.</dd>
            <dt>Energy</dt>
            <dd>Roughly {{ $wh($fp['wh']) }} (somewhere between {{ $wh($fp['low']) }} and {{ $wh($fp['high']) }}): a 10 W LED bulb for {{ $led >= 1 ? round($led).' min' : round($led * 60).' s' }}, or {{ $fp['wh'] >= 0.15 ? round(100 * $fp['wh'] / 15).'%' : 'under 1%' }} of a phone charge. About {{ number_format($fp['co2_g'], $fp['co2_g'] < 1 ? 2 : 1) }} g of CO₂ and {{ number_format($fp['water_ml'], $fp['water_ml'] < 1 ? 2 : 1) }} mL of cooling water. <a href="{{ route('about') }}#footprint">An estimate: how it's worked out</a>.</dd>
            @if ($meta || $cost)
                <dt>Request</dt>
                <dd>@if ($meta){{ \App\Bas\Tutor::modelLabel($meta['model'] ?? '') }}, effort {{ $meta['effort'] ?? '?' }}, {{ number_format(($meta['ms'] ?? 0) / 1000, 1) }} s.@endif @if ($cost) {{ $cost }} at list prices{{ $turn->key_source === 'server' ? ', from your free use' : ', on your API key' }}.@endif</dd>
            @endif
        </dl>
    </details>
@endif
