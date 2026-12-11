{{-- A short line from one of the readings (or an adage), signed with the author's name; a click shows where it is from. --}}
@php($quote = config('bas.home_quotes') ? app(\App\Readings\ReadingLibrary::class)->quotes()->where('home', true)->shuffle()->first() : null)
@if ($quote)
    <figure class="bas-greeting" x-data="{ open: false }">
        <blockquote class="bas-math">{{ $quote->display() }}</blockquote>
        <figcaption>
            <button type="button" class="bas-greeting-who" @click="open = ! open" :aria-expanded="open">— {{ $quote->name ?? $quote->reading?->author }}</button>
            <span class="bas-greeting-ref" x-show="open" x-cloak>
                @if ($quote->reading)
                    {!! $quote->reading->referenceHtml() !!} {{ \App\Readings\Cite::page($quote->page, \App\Readings\Reference::CHICAGO) }}
                @else
                    {{ $quote->note }}
                @endif
            </span>
        </figcaption>
    </figure>
@endif
