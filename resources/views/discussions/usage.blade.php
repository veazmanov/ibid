{{-- What this reply cost, and a rough data-centre footprint (App\Bas\Footprint; method on the About page). Quiet until opened. Token counts are on the admin's usage page. --}}
@php($u = $turn->usage ?? null)
@if (is_array($u) && isset($u['output_tokens']))
    @php($meta = $u['ibid'] ?? [])
    @php($fp = \App\Bas\Footprint::of($u, $meta['model'] ?? ($turn->find ? config('bas.anthropic.find_model') : $discussion->modelId())))
    @php($thinking = round(100 * ($u['output_tokens_details']['thinking_tokens'] ?? 0) / max(1, $u['output_tokens'])))
    @php($wh = \App\Bas\Footprint::wh(...))
    @php($cost = $turn->cost_usd !== null ? \App\Bas\Amount::about($turn->cost_usd) : null)
    @php($led = $fp['wh'] / 10 * 60)
    <details class="bas-spent">
        <summary>{{ $cost ? $cost.' · ' : '' }}≈ {{ $wh($fp['wh']) }}</summary>
        <dl>
            @if ($cost)
                <dt>Cost</dt>
                <dd>{{ ucfirst($cost) }}{{ $turn->key_source === 'server' ? ', from your free use' : ', on your API key' }}.</dd>
            @endif
            @if ($meta['words'] ?? 0)
                <dt>Read</dt>
                <dd>About {{ \App\Bas\Amount::words($meta['words']) }}{{ $discussion->reading_slug ? ': the text'.($turn->find ? '' : ', the chat so far, and your file if you added one') : ' of the chat so far, and your file if you added one' }}. It is all sent again with every question, but for an hour after the last one, reading it again costs far less.</dd>
            @endif
            @if ($thinking > 0)
                <dt>Thinking</dt>
                <dd>{{ $thinking }}% of what Ibid wrote was thinking: reasoning before the reply, which you don't see but which is computed and billed like the rest.</dd>
            @endif
            <dt>Energy</dt>
            <dd>Roughly {{ $wh($fp['wh']) }} (somewhere between {{ $wh($fp['low']) }} and {{ $wh($fp['high']) }}): a 10 W LED bulb for {{ $led >= 1 ? round($led).' min' : round($led * 60).' s' }}, or {{ $fp['wh'] >= 0.15 ? round(100 * $fp['wh'] / 15).'%' : 'under 1%' }} of a phone charge. About {{ number_format($fp['co2_g'], $fp['co2_g'] < 1 ? 2 : 1) }} g of CO₂ and {{ number_format($fp['water_ml'], $fp['water_ml'] < 1 ? 2 : 1) }} mL of cooling water. <a href="{{ route('about') }}#footprint">An estimate: how it's worked out</a>.</dd>
            @if (isset($meta['model']))
                <dt>Model</dt>
                <dd>{{ \App\Bas\Tutor::modelLabel($meta['model']) }}, effort {{ $meta['effort'] ?? '?' }}, {{ number_format(($meta['ms'] ?? 0) / 1000, 1) }} s.</dd>
            @endif
        </dl>
    </details>
@endif
