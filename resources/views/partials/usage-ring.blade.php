{{-- A small ring in the header: how much free use is left. Only for readers on the free credit. --}}
@php($user = auth()->user())
@php($left = $user?->hasApiKey() ? null : $user?->freeCreditLeft())
@php($total = (float) config('bas.anthropic.free_credit_usd'))
@if ($user && $left !== null && $total > 0 && filled(config('bas.anthropic.server_key')))
    @php($fraction = max(0, min(1, $left / $total)))
    @php($c = 2 * M_PI * 7)
    <a href="{{ route('settings') }}" class="bas-usage {{ $fraction <= 0.2 ? 'is-low' : '' }}"
        title="{{ \App\Bas\Amount::eur($left) }} of {{ \App\Bas\Amount::eur($total) }} free use left"
        aria-label="{{ \App\Bas\Amount::eur($left) }} of {{ \App\Bas\Amount::eur($total) }} free use left">
        <svg viewBox="0 0 18 18" width="18" height="18" aria-hidden="true">
            <circle cx="9" cy="9" r="7" class="bas-usage-track" />
            <circle cx="9" cy="9" r="7" class="bas-usage-fill"
                stroke-dasharray="{{ round($c * $fraction, 2) }} {{ round($c, 2) }}" transform="rotate(-90 9 9)" />
        </svg>
        <span>{{ \App\Bas\Amount::eur($left) }} free</span>
    </a>
@endif
