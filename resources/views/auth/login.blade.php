<x-guest-layout :brand="false">
<div class="bas-landing">
    {{-- Tagline and login box, with the example exchange right below them on the first screen. --}}
    <div class="bas-hero">
    <div class="flex justify-center mb-4">
        <span class="bas-brand"><span class="bas-brand-name" style="font-size: 30px;">Ibid.</span></span>
    </div>
    @php($roles = config('bas.tagline_roles'))
    <h1 class="bas-tagline"><em>Your scrupulous <span class="bas-role" x-data="basRotate(@js($roles))" :class="{ 'is-out': out }" x-text="role">{{ $roles[0] }}</span></em></h1>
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
    </div>
    {{-- A demo conversation, picked at random from resources/demos on each visit. --}}
    @php($demo = app(\App\Readings\ReadingLibrary::class)->demos()->shuffle()->first())
    @if ($demo)
        <div class="bas-example" id="example">
            <p class="bas-example-label">{{ __('An example exchange') }}</p>
            @include('partials.demo', ['demo' => $demo])
        </div>
    @endif
</div>
</x-guest-layout>
