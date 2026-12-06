<x-app-layout title="Search">
    <h1 class="bas-h1">Search the readings</h1>

    <form method="GET" action="{{ route('search') }}" class="bas-search mb-6" role="search">
        <input type="search" name="q" value="{{ $query }}" class="rp-input" placeholder="A word or phrase, e.g. &quot;College of Fort William&quot;" aria-label="Search the readings" autofocus>
        <button type="submit" class="rp-btn rp-btn-solid">Search</button>
    </form>

    @if ($query !== '' && $terms === [])
        <p class="bas-meta">Type at least two letters.</p>
    @elseif ($terms !== [])
        <p class="bas-meta mb-6">
            @if ($total === 0)
                No page of any reading has {{ count($terms) > 1 ? 'all of those words' : 'that' }}.
            @else
                {{ $total }} {{ $total === 1 ? 'page' : 'pages' }} in {{ count($results) }} {{ count($results) === 1 ? 'reading' : 'readings' }}{{ $total > \App\Http\Controllers\SearchController::LIMIT ? ', showing the first '.\App\Http\Controllers\SearchController::LIMIT : '' }}.
            @endif
        </p>

        @foreach ($results as $hit)
            <section class="mb-8">
                <h2 class="bas-h2 mb-1">{{ $hit['reading']->author }} ({{ $hit['reading']->year }}), <em>{{ $hit['reading']->title }}</em></h2>
                <p class="bas-meta mb-3">{{ $hit['course'] }}, week {{ $hit['reading']->week }} · <a href="{{ route('readings.show', $hit['reading']->slug) }}">Start a chat</a></p>
                @foreach ($hit['pages'] as $p)
                    <figure class="bas-quote bas-search-hit">
                        <blockquote>{!! collect($p['snippet'])->map(fn ($bit, $i) => $i % 2 ? '<mark>'.e($bit).'</mark>' : e($bit))->implode('') !!}</blockquote>
                        <figcaption>{{ $hit['reading']->author }}, {{ $p['page'] }}</figcaption>
                    </figure>
                @endforeach
            </section>
        @endforeach
    @endif
</x-app-layout>
