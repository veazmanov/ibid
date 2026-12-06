<x-guest-layout>
<div class="bas-landing">
    <section>
        <h1 class="bas-tagline">Ibid: <em>your close reading partner</em></h1>
        <p class="bas-landing-lede">Ibid asks you questions about one of your course readings, reads your answer against the text, and always sends you back to the page.</p>

        {{-- A sample exchange, written by hand for this page; the quotation is Hempel's own words. --}}
        <div class="bas-chat bas-sample" aria-label="A sample exchange with Ibid">
            <div class="bas-msg is-bas">
                <div class="bas-bubble">
                    <div class="bas-who">Question 2 of 5</div>
                    <div class="bas-prose">Hempel opens with Dewey's soap bubbles. What does he say the explanation of why the bubbles grow and recede is built from?</div>
                </div>
            </div>
            <div class="bas-msg is-me">
                <div class="bas-bubble bas-free-answer">From the facts of the case: the tumblers came out of hot suds, cool air got trapped inside them, there was a film of soapy water on the plate. Put those together and you can see why the bubbles behaved as they did.</div>
            </div>
            <div class="bas-msg is-bas">
                <div class="bas-bubble bas-feedback is-partly">
                    <div class="bas-who">Partly</div>
                    <div class="bas-prose">You have the first half: the particular facts. But Hempel insists those facts explain nothing on their own. The argument also leans on general laws, such as the gas laws, even when nobody spells them out. That second ingredient is what makes the explanation a deductive argument:</div>
                    @include('discussions.citations', ['author' => 'Hempel', 'citations' => [
                        ['quote' => 'These may be divided into two groups: (i) particular facts and (ii) uniformities expressed by general laws.', 'highlight' => '(ii) uniformities expressed by general laws', 'page' => 'p. 685', 'verified' => true],
                    ]])
                </div>
            </div>
        </div>
        <p class="bas-sample-caption">A sample exchange on Hempel (1962), <em>Two basic types of scientific explanation</em>.</p>
    </section>

    <div class="bas-login-card">
    @if (session('status') === 'login-link-sent')
        <div class="rp-flash mb-4">
            {{ __("Check your email: we've sent you a link to log in.") }}
        </div>
    @elseif (session('status') === 'request-pending')
        <div class="rp-flash mb-4">
            {{ __("You're on the wait-list. Victor Azmanov approves new readers by hand; you'll get an email with your login link once your request is approved.") }}
        </div>
    @elseif (session('status'))
        <div class="rp-flash mb-4">{{ session('status') }}</div>
    @endif

    <p class="text-sm mb-3" style="color: var(--ink-soft);">
        <a href="{{ route('about') }}" style="color: inherit; text-decoration: underline;">How Ibid works</a>
    </p>
    <div class="text-sm mb-4" style="color: var(--ink-soft);">
        <p class="mb-2"><strong style="color: var(--ink);">{{ __('Already a reader?') }}</strong> {{ __("Enter your email and we'll send you a link to log in.") }}</p>
        <p><strong style="color: var(--ink);">{{ __('New here?') }}</strong> {!! __('Enter your email to join the wait-list. Ibid is a small personal project, so every new reader is approved by hand by :name. Once you are approved, you will get an email with your login link.', ['name' => '<a href="https://azmanov.net" style="color: inherit; text-decoration: underline;">Victor Azmanov</a>']) !!}</p>
    </div>

    <form method="POST" action="{{ route('login.link') }}" class="space-y-4"
        x-data="{ submitting: false }" @submit="submitting = true">
        @csrf

        <div style="position:absolute;left:-9999px;" aria-hidden="true">
            <label for="website">Leave this field empty</label>
            <input type="text" name="website" id="website" tabindex="-1" autocomplete="off">
        </div>

        <div>
            <label for="email" class="text-xs font-semibold uppercase tracking-wide" style="color: var(--ink-soft);">{{ __('Email') }}</label>
            <input id="email" class="rp-input mt-1" type="email" name="email" value="{{ old('email') }}" required
                autocomplete="username">
            @error('email')
                <p class="rp-error mt-1">{{ $message }}</p>
            @enderror
        </div>

        <div class="flex items-center justify-end pt-2">
            <button type="submit" class="rp-btn rp-btn-solid" x-bind:disabled="submitting">
                <span x-show="!submitting">{{ __('Log in or join the wait-list') }}</span>
                <span x-show="submitting" x-cloak>{{ __('Sending...') }}</span>
            </button>
        </div>
    </form>
    </div>
</div>
</x-guest-layout>
