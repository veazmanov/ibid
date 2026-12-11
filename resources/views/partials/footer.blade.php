<footer class="px-4 py-8 text-center text-sm" style="color: var(--ink-soft);">
    <p class="bas-footer-issues">Issues? Email <a href="mailto:{{ config('bas.contact_email') }}">{{ config('bas.contact_email') }}</a></p>
    <a href="{{ route('about') }}" style="color: inherit; text-decoration: underline;">About</a>
    · <a href="{{ route('privacy') }}" style="color: inherit; text-decoration: underline;">Privacy</a>
    · @include('partials.theme-toggle')
</footer>
