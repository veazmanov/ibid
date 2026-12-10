@php($left = $user->freeCreditLeft())
@if ($user->hasApiKey())
    {{-- Using their own key: nothing to say. --}}
@elseif ($left === null)
    {{-- Admin: unlimited use of the server key. --}}
@elseif ($left > 0)
    <div class="bas-question mb-8">
        You have <strong>${{ number_format($left, 2) }}</strong> of free use left
        ({{ \App\Bas\Tutor::modelLabel() }} costs {{ \App\Bas\Tutor::perToken() }}; a reading Ibid has already read is re-read from a cache at a twentieth of the reading price).
        After that, Ibid will ask for your own Anthropic API key, or you can write to <a href="mailto:{{ config('bas.contact_email') }}">{{ config('bas.contact_email') }}</a> and we'll work something out.
        @unless (request()->routeIs('settings'))
            <a href="{{ route('settings') }}">Add it now</a>.
        @endunless
    </div>
@else
    <div class="bas-question mb-8">
        @if ($user->server_spend_usd > 0)
            Your free use is used up. Add your own Anthropic API key to keep going.
        @else
            Ibid needs your own Anthropic API key before it can start a chat.
        @endif
        @unless (request()->routeIs('settings'))
            <a href="{{ route('settings') }}">Add your key</a>.
        @endunless
        <div class="mt-2">Rather not deal with API keys? Write to <a href="mailto:{{ config('bas.contact_email') }}">{{ config('bas.contact_email') }}</a> and we'll work something out.</div>
    </div>
@endif
