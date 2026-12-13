{{-- The whole transcription, page by page. Public-domain works for everyone, the rest for admins (the route checks). --}}
<x-app-layout :title="$reading->author.' ('.$reading->year.'), transcription'">
    @include('partials.breadcrumb', ['crumbs' => array_filter([
        route('library') => 'Library',
        ($canChat ? route('readings.show', $reading->slug) : '-') => $canChat ? $reading->author.' ('.$reading->year.')' : null,
        '' => 'Transcription',
    ])])
    <h1 class="bas-h1">{{ $reading->author }} ({{ $reading->year }}), <em>{{ $reading->title }}</em></h1>
    <p class="bas-meta {{ $reading->publicDomain && $reading->note ? 'mb-2' : 'mb-6' }}">The transcription Ibid reads, as it is. {{ $reading->publicDomain ? 'This work is in the public domain, so every reader can open it.' : 'Only you can see this page.' }}@if (auth()->user()->isAdmin()) To fix a typo, run <code>./dev-transcriptions</code>.@endif</p>
    {{-- Where the text comes from, with any credit its transcribers ask for. --}}
    @if ($reading->publicDomain && $reading->note)<p class="bas-meta mb-6">{{ $reading->note }}</p>@endif
    @include('partials.transcription-warning')
    <nav class="bas-meta mb-6">@foreach (array_keys($pages) as $label)<a href="#{{ \Illuminate\Support\Str::slug($label) }}">{{ preg_replace('/^p\. /', '', $label) }}</a>{{ $loop->last ? '' : ' · ' }}@endforeach</nav>
    @foreach ($pages as $label => $text)
        <section id="{{ \Illuminate\Support\Str::slug($label) }}" class="bas-transcript-page">
            <h2 class="bas-meta mb-2">{{ $label }}</h2>
            <div class="bas-transcript">{{ trim($text) }}</div>
        </section>
    @endforeach
</x-app-layout>
