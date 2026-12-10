{{-- What Ibid adds from general knowledge: set apart from the text and its quotations. --}}
@if (filled($turn->beyond ?? null))
    <div class="bas-beyond">
        <div class="bas-beyond-label" title="Not from a reading: Ibid's general knowledge, with no page to check it against. Verify it before you rely on it.">{{ filled($turn->body) ? 'Beyond the text · general knowledge, unchecked' : 'General knowledge · unchecked, no reading attached' }}</div>
        <div class="bas-prose bas-math">{{ \App\Bas\Tutor::plain($turn->beyond) }}</div>
    </div>
@endif
