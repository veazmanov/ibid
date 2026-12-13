{{-- Block quotations from the text, with the words that carry the point highlighted. --}}
@php($citeStyle = \App\Readings\Cite::forDiscussion($discussion ?? null))
@foreach ($citations ?? [] as $c)
    @php($hl = $c['highlight'] ?? '')
    {{-- With a second reading attached, each quotation says whose it is. --}}
    @php($cAuthor = $c['author'] ?? ($author ?? null))
    @php($cSlug = $c['reading'] ?? ($textSlug ?? null))
    @php($at = $hl !== '' ? mb_stripos($c['quote'], $hl) : false)
    <figure class="bas-quote {{ $c['verified'] ? '' : 'is-unverified' }}">
        <blockquote class="bas-math">@if ($at !== false){{ mb_substr($c['quote'], 0, $at) }}<mark>{{ mb_substr($c['quote'], $at, mb_strlen($hl)) }}</mark>{{ mb_substr($c['quote'], $at + mb_strlen($hl)) }}@else{{ $c['quote'] }}@endif</blockquote>
        <figcaption>
            {{ $cAuthor ?? '' }}{{ isset($cAuthor) ? ', ' : '' }}@if (! empty($cSlug) && app(\App\Readings\ReadingLibrary::class)->find($cSlug)?->transcriptionOpenTo(auth()->user()))<a href="{{ route('readings.text', $cSlug) }}#{{ \Illuminate\Support\Str::slug(preg_replace('/–.*$/u', '', str_replace('pp.', 'p.', $c['page']))) }}" title="Open the transcription at this page">{{ \App\Readings\Cite::page($c['page'], $citeStyle) }}</a>@else{{ \App\Readings\Cite::page($c['page'], $citeStyle) }}@endif
            @unless ($c['verified'])
                <span class="bas-cite-flag" title="This passage could not be found in the transcription; check it against the text.">not found in text</span>
            @endunless
        </figcaption>
        {{-- The author's own footnotes on these words: where the quoted source comes from. --}}
        @foreach ($c['notes'] ?? [] as $note)
            @php($lead = preg_match('/^(.{20,200}?[.;])\s(?=\p{Lu})/u', $note['text'], $mm) ? $mm[1] : $note['text'])
            @if ($lead === $note['text'])
                <p class="bas-quote-note"><span class="bas-quote-note-n">Note {{ $note['n'] }}</span> {{ $note['text'] }}</p>
            @else
                <details class="bas-quote-note"><summary><span class="bas-quote-note-n">Note {{ $note['n'] }}</span> {{ $lead }} <span class="bas-quote-note-more">More</span></summary>{{ trim(mb_substr($note['text'], mb_strlen($lead))) }}</details>
            @endif
        @endforeach
    </figure>
@endforeach
