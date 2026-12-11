<x-app-layout :title="$course['title']">
    @include('partials.breadcrumb', ['crumbs' => [route('library') => 'Library', '' => $course['title']]])
    @php($courseSlug = request()->route('course'))
    @php($style = \App\Readings\Cite::style($courseSlug))
    <div class="flex items-start justify-between gap-4 flex-wrap">
        <h1 class="bas-h1">{{ $course['name'] }}</h1>
        @include('partials.cite-style', ['courseName' => $course['title']])
    </div>
    @unless ($open)
        <div class="rp-flash mb-6">Unavailable. You can see this course's readings, but not start a chat.</div>
    @endunless
    <p class="bas-lede">{{ $course['intro'] ? $course['intro'].' ' : '' }}Pick a reading to find a passage, ask a question, or take a quiz on its key terms or main arguments. Every answer points you to the page.</p>

    {{-- Search the references (author, year, title, journal), not the texts. Filters as you type; without JavaScript the form reloads the page. --}}
    <div x-data="basRefSearch(@js($query))">
    <form method="GET" action="{{ route('courses.show', request()->route('course')) }}" class="bas-search mb-8" role="search" @submit.prevent>
        <input type="search" name="q" x-model="q" value="{{ $query }}" class="rp-input" placeholder="Search the references: author, year, title, journal" aria-label="Search this course's references">
        <noscript><button type="submit" class="rp-btn">Search</button></noscript>
    </form>

    @php($myTags = auth()->user()->tagsByReading())
    @php($here = collect($course['weeks'])->flatten(1)->flatMap(fn ($r) => $myTags[$r->slug] ?? [])->unique()->sort()->values())
    @if ($here->isNotEmpty())
        <div class="bas-tag-filter mb-6" role="group" aria-label="Show readings with one of your tags">
            <button type="button" class="bas-tag" :class="tag === '' && 'is-on'" @click="tag = ''">All</button>
            @foreach ($here as $t)
                <button type="button" class="bas-tag" :class="tag === @js($t) && 'is-on'" @click="tag = tag === @js($t) ? '' : @js($t)">{{ $t }}</button>
            @endforeach
        </div>
    @endif
    @if ($course['weeks']->isEmpty())
        <p class="bas-meta">No reference in this course matches “{{ $query }}”.</p>
    @endif
    <p class="bas-meta" x-show="q.trim() !== '' && ! has($root)" x-cloak>No reference in this course matches “<span x-text="q.trim()"></span>”.</p>

    @foreach ($course['weeks'] as $week => $readings)
        <section class="mb-8" x-show="has($el)">
            @unless ($course['flat'])<h3 class="bas-h2">{{ $course['catalogue'] ? '' : "Week {$week}: " }}{{ $readings->first()->weekTitle }}</h3>@endunless
            <ul class="space-y-3">
                @foreach ($readings as $reading)
                    @php($clickable = $open && $reading->isAvailable())
                    <li class="bas-reading {{ $clickable ? 'is-clickable' : 'is-unavailable' }}" data-ref="{{ $reading->referenceForSearch() }}" data-tags='@json($myTags[$reading->slug] ?? [])' x-show="matches($el.dataset.ref, $el)">
                        <div class="bas-ref">{!! $reading->referenceHtml($style) !!}
                            @if ($clickable)@include('partials.tags', ['slug' => $reading->slug, 'tags' => $myTags[$reading->slug] ?? []])@endif
                        </div>
                        <div class="bas-reading-action">
                            @if (! $open)
                                <span class="bas-meta">Unavailable</span>
                            @elseif ($reading->isAvailable())
                                {{-- The whole card opens the reading. --}}
                                <a class="bas-card-link" href="{{ route('readings.show', $reading->slug) }}" aria-label="Open {{ $reading->author }} ({{ $reading->year }})"></a>
                                <span class="bas-meta">{{ \App\Readings\Cite::page($reading->pageRange(), $style) }} ›</span>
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
