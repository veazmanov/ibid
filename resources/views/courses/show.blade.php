<x-app-layout :title="$course['title']">
    @include('partials.breadcrumb', ['crumbs' => [route('home') => 'Courses', '' => $course['title']]])
    <h1 class="bas-h1">{{ $course['name'] }}</h1>
    @unless ($open)
        <div class="rp-flash mb-6">Unavailable. You can see this course's readings, but not start a chat.</div>
    @endunless
    <p class="bas-lede">Pick a reading and start a chat. <strong>Terms</strong> checks that you've got the author's key words the way the author uses them; <strong>Arguments</strong> walks through what the author is doing, step by step; in a <strong>Free discussion</strong> you ask Ibid about the text. Every answer points you to the page.</p>

    {{-- Search the references (author, year, title, journal), not the texts. Filters as you type; without JavaScript the form reloads the page. --}}
    <div x-data="basRefSearch(@js($query))">
    <form method="GET" action="{{ route('courses.show', request()->route('course')) }}" class="bas-search mb-8" role="search" @submit.prevent>
        <input type="search" name="q" x-model="q" value="{{ $query }}" class="rp-input" placeholder="Search the references: author, year, title, journal" aria-label="Search this course's references">
        <noscript><button type="submit" class="rp-btn">Search</button></noscript>
    </form>

    @if ($course['weeks']->isEmpty())
        <p class="bas-meta">No reference in this course matches “{{ $query }}”.</p>
    @endif
    <p class="bas-meta" x-show="q.trim() !== '' && ! has($root)" x-cloak>No reference in this course matches “<span x-text="q.trim()"></span>”.</p>

    @foreach ($course['weeks'] as $week => $readings)
        <section class="mb-8" x-show="has($el)">
            <h3 class="bas-h2">Week {{ $week }}: {{ $readings->first()->weekTitle }}</h3>
            <ul class="space-y-3">
                @foreach ($readings as $reading)
                    <li class="bas-reading {{ $open && $reading->isAvailable() ? '' : 'is-unavailable' }}" data-ref="{{ $reading->referenceForSearch() }}" x-show="matches($el.dataset.ref)">
                        <div class="bas-ref">{!! $reading->apaHtml() !!}</div>
                        <div class="bas-reading-action">
                            @if (! $open)
                                <span class="bas-meta">Unavailable</span>
                            @elseif ($reading->isAvailable())
                                <a class="rp-btn rp-btn-solid" href="{{ route('readings.show', $reading->slug) }}">Start chat</a>
                                <span class="bas-meta">{{ $reading->pageRange() }}</span>
                            @else
                                <span class="bas-meta">No transcription yet</span>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>
    @endforeach
    </div>
</x-app-layout>
