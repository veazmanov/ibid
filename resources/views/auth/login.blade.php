<x-guest-layout>
<div class="bas-landing">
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
    {{-- A sample exchange, written by hand for this page; the quotation is Hempel's own words. Hidden until asked for. --}}
    <div x-data="{ open: false }" class="bas-example">
        <div class="bas-chat bas-sample" x-show="open" x-cloak x-transition.opacity aria-label="A sample exchange with Ibid on Hempel">
            <div class="bas-msg is-bas">
                <div class="bas-bubble">
                    <div class="bas-who">Question 2 of 5</div>
                    <div class="bas-prose">Hempel opens with Dewey's soap bubbles. What does he say the explanation of why the bubbles grow and recede is built from?</div>
                </div>
            </div>
            <div class="bas-msg is-me">
                <div class="bas-bubble bas-free-answer">From the facts of the case: the tumblers came out of hot suds, cool air got trapped inside them, there was a film of soapy water on the plate.</div>
            </div>
            <div class="bas-msg is-bas">
                <div class="bas-bubble bas-feedback is-partly">
                    <div class="bas-who">Partly</div>
                    <div class="bas-prose">You have the first half: the particular facts. But Hempel insists the argument also leans on general laws, such as the gas laws, even when nobody spells them out:</div>
                    @include('discussions.citations', ['author' => 'Hempel', 'citations' => [
                        ['quote' => 'These may be divided into two groups: (i) particular facts and (ii) uniformities expressed by general laws.', 'highlight' => '(ii) uniformities expressed by general laws', 'page' => 'p. 685', 'verified' => true],
                    ]])
                </div>
            </div>
        </div>
        <p class="bas-example-toggle">
            <button type="button" class="bas-link" @click="open = ! open" x-text="open ? 'Hide the example' : 'See an example exchange'">See an example exchange</button>
        </p>
    </div>
</div>
</x-guest-layout>
