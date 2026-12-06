<x-guest-layout :brand="false">
<div class="bas-landing">
    {{-- The first screen: tagline and login box, centred; the example exchange waits below. --}}
    <div class="bas-hero">
    <div class="flex justify-center mb-4">
        <span class="bas-brand"><span class="bas-brand-name" style="font-size: 30px;">Ibid.</span></span>
    </div>
    <h1 class="bas-tagline"><em>Your close reading partner</em></h1>
    @include('partials.greeting')

    <div class="bas-login">
        @if (session('status') === 'login-link-sent')
            <div class="rp-flash mb-4">{{ __("Check your email: we've sent you a link to log in.") }}</div>
        @elseif (session('status') === 'request-pending')
            <div class="rp-flash mb-4">{{ __("You're on the wait-list. Victor Azmanov approves new readers by hand; you'll get an email with your login link once your request is approved.") }}</div>
        @elseif (session('status'))
            <div class="rp-flash mb-4">{{ session('status') }}</div>
        @endif

        <form method="POST" action="{{ route('login.link') }}" x-data="{ submitting: false }" @submit="submitting = true">
            @csrf
            <div style="display: none;" aria-hidden="true">
                <label for="website">Leave this field empty</label>
                <input type="text" name="website" id="website" tabindex="-1" autocomplete="off">
            </div>

            <label for="email" class="sr-only">{{ __('Email') }}</label>
            <div class="bas-login-row">
                <input id="email" class="rp-input" type="email" name="email" value="{{ old('email') }}" required
                    autocomplete="username" placeholder="Your email">
                <button type="submit" class="rp-btn rp-btn-solid" x-bind:disabled="submitting">
                    <span x-show="!submitting">{{ __('Log in or join') }}</span>
                    <span x-show="submitting" x-cloak>{{ __('Sending...') }}</span>
                </button>
            </div>
            @error('email')
                <p class="rp-error mt-1">{{ $message }}</p>
            @enderror
        </form>
        <p class="bas-login-note">
            {!! __("We'll email you a link. New readers join a wait-list and are approved by hand by :name.", ['name' => '<a href="https://azmanov.net">Victor Azmanov</a>']) !!}
            <a href="{{ route('about') }}">How Ibid works</a>
        </p>
    </div>
    <p class="bas-example-hint">An example exchange <span aria-hidden="true">↓</span></p>
    </div>
    {{-- A sample exchange, written by hand for this page; the quotation is Woodward's own words. Below the fold: each message comes in as it scrolls into view. --}}
    <div class="bas-example">
        <div class="bas-chat bas-sample" x-data="basReveal" aria-label="A sample exchange with Ibid on Woodward">
            <div class="bas-msg is-bas bas-reveal">
                <div class="bas-bubble">
                    <div class="bas-who">Question 3</div>
                    <div class="bas-prose">Woodward ties explanation to manipulation. Why, on his view, doesn't a falling barometer explain a storm, even though it reliably predicts one?</div>
                </div>
            </div>
            <div class="bas-msg is-me bas-reveal">
                <div class="bas-bubble bas-free-answer">Because moving the barometer needle won't bring on a storm. Both are effects of the drop in air pressure.</div>
            </div>
            <div class="bas-msg is-bas bas-reveal">
                <div class="bas-bubble bas-feedback is-correct">
                    <div class="bas-who">Right</div>
                    <div class="bas-prose">Yes. Prediction isn't enough: an explanation has to show what would change if you intervened.</div>
                    @include('discussions.citations', ['author' => 'Woodward', 'citations' => [
                        ['quote' => 'By contrast, one cannot manipulate whether or not a storm occurs by altering the position of a barometer dial.', 'highlight' => 'manipulate whether or not a storm occurs', 'page' => 'p. 16', 'verified' => true],
                    ]])
                </div>
            </div>
        </div>
    </div>
</div>
</x-guest-layout>
