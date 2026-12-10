{{-- What Ibid adds from general knowledge: set apart from the text and its quotations. --}}
@if (filled($turn->beyond ?? null))
    <div class="bas-beyond">
        <div class="bas-beyond-label" title="Not from the reading: Ibid's general knowledge, with no page to check it against. Verify it before you rely on it.">Beyond the text · general knowledge, unchecked</div>
        <div class="bas-prose bas-math">{{ \App\Bas\Tutor::plain($turn->beyond) }}</div>
    </div>
@endif
