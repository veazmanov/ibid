{{-- What Ibid adds from general knowledge: set apart from the text and its quotations. --}}
@if (filled($turn->beyond ?? null))
    <div class="bas-beyond">
        <div class="bas-beyond-label" title="Not from a reading: Ibid's general knowledge{{ empty($turn->sources) ? ', with no page to check it against' : ', based on the Wikipedia articles linked below' }}. Verify it before you rely on it.">{{ filled($turn->body) ? 'Beyond the text · general knowledge' : 'General knowledge · no reading attached' }}{{ empty($turn->sources) ? ', unchecked' : '' }}</div>
        <div class="bas-prose bas-math">{{ \App\Bas\Tutor::plain($turn->beyond) }}</div>
        @if (! empty($turn->sources))
            <p class="bas-beyond-sources">Checked against Wikipedia: @foreach ($turn->sources as $i => $source){{ $i ? ', ' : '' }}<a href="{{ $source['url'] }}" target="_blank" rel="noopener">{{ $source['title'] }}</a>@endforeach</p>
        @endif
    </div>
@endif
