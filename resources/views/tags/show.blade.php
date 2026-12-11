<x-app-layout :title="'Tag: '.$tag">
    @include('partials.breadcrumb', ['crumbs' => [route('library') => 'Library', '' => $tag]])
    <h1 class="bas-h1">{{ $tag }}</h1>
    <p class="bas-lede">The readings you tagged “{{ $tag }}”, from every collection. Your tags are your own: no one else sees them.</p>
    @if ($readings->isEmpty())
        <p class="bas-meta">No readings have this tag any more.</p>
    @endif
    <ul class="space-y-3">
        @foreach ($readings as $reading)
            @php($style = \App\Readings\Cite::style($reading->course))
            <li class="bas-reading is-clickable">
                <div class="bas-ref">{!! $reading->referenceHtml($style) !!}@include('partials.tags', ['slug' => $reading->slug])</div>
                <div class="bas-reading-action">
                    <a class="bas-card-link" href="{{ route('readings.show', $reading->slug) }}" aria-label="Open {{ $reading->author }} ({{ $reading->year }})"></a>
                    <span class="bas-meta">{{ \App\Readings\Cite::page($reading->pageRange(), $style) }} ›</span>
                </div>
            </li>
        @endforeach
    </ul>
</x-app-layout>
