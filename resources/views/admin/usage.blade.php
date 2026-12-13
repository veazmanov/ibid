<x-app-layout title="Usage">
    <h1 class="bas-h1">Usage</h1>
    <p class="bas-lede">Tokens and list prices, for checking costs. Only admins see this; readers see words and euros (at ${{ config('bas.usd_per_eur') }} to the euro). Naming chats isn't counted here: it costs a fraction of a cent.</p>

    <h2 class="bas-h2">Prices, in dollars per million tokens</h2>
    <div class="bas-table-wrap"><table class="bas-table">
        <thead><tr><th>Model</th><th>New input</th><th>Cache write (1 h)</th><th>Cache read</th><th>Output</th></tr></thead>
        <tbody>
            @foreach (collect(config('bas.anthropic.models'))->map(fn ($m) => $m['prices'])->put(config('bas.anthropic.find_model'), config('bas.anthropic.find_prices')) as $id => $p)
                <tr><td>{{ \App\Bas\Tutor::modelLabel($id) }}@isset($p['long_context']) <span class="bas-meta">×{{ $p['long_context']['times'] }} above {{ number_format($p['long_context']['above']) }}</span>@endisset</td>
                    @foreach (['input', 'cache_write_1h', 'cache_read', 'output'] as $k)<td>${{ number_format($p[$k], 2) }}</td>@endforeach</tr>
            @endforeach
        </tbody>
    </table></div>

    <h2 class="bas-h2 mt-8">The last {{ $days }} days, in tokens</h2>
    <div class="bas-table-wrap"><table class="bas-table">
        <thead><tr><th>Model</th><th>Replies</th><th>New input</th><th>Cache write</th><th>Cache read</th><th>Output</th><th>of it thinking</th><th>Cost</th></tr></thead>
        <tbody>
            @forelse ($models as $id => $m)
                <tr><td>{{ \App\Bas\Tutor::modelLabel($id) }}</td>@foreach (['replies', 'new', 'written', 'read', 'out', 'thinking'] as $k)<td>{{ number_format($m[$k]) }}</td>@endforeach<td>${{ number_format($m['cost'], 2) }}</td></tr>
            @empty
                <tr><td colspan="8">Nothing yet.</td></tr>
            @endforelse
        </tbody>
    </table></div>

    @if ($replies->isNotEmpty())
        <h2 class="bas-h2 mt-8">Latest replies</h2>
        <div class="bas-table-wrap"><table class="bas-table">
            <thead><tr><th>When</th><th>Kind</th><th>Model</th><th>New input</th><th>Cache write</th><th>Cache read</th><th>Output</th><th>of it thinking</th><th>Cost</th><th>Key</th></tr></thead>
            <tbody>
                @foreach ($replies as $r)
                    <tr><td>{{ $r['at']->timezone('Europe/Amsterdam')->format('j M H:i') }}</td><td>{{ $r['kind'] }}</td><td>{{ \App\Bas\Tutor::modelLabel($r['model']) }}</td>@foreach (['new', 'written', 'read', 'out', 'thinking'] as $k)<td>{{ number_format($r[$k]) }}</td>@endforeach<td>${{ number_format($r['cost'], 4) }}</td><td>{{ $r['key'] }}</td></tr>
                @endforeach
            </tbody>
        </table></div>
    @endif
</x-app-layout>
