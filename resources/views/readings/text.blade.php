{{-- The whole transcription, page by page. Admin only (the route refuses everyone else). --}}
<x-app-layout :title="$reading->author.' ('.$reading->year.'), transcription'">
    @include('partials.breadcrumb', ['crumbs' => [
        route('library') => 'Library',
        route('readings.show', $reading->slug) => $reading->author.' ('.$reading->year.')',
        '' => 'Transcription',
    ]])
    <h1 class="bas-h1">{{ $reading->author }} ({{ $reading->year }}), <em>{{ $reading->title }}</em></h1>
    <p class="bas-meta mb-6">The transcription Ibid reads, as it is. Only you can see this page. To fix a typo, run <code>./dev-transcriptions</code>.</p>
    @include('partials.transcription-warning')
    <nav class="bas-meta mb-6">@foreach (array_keys($pages) as $label)<a href="#{{ \Illuminate\Support\Str::slug($label) }}">{{ preg_replace('/^p\. /', '', $label) }}</a>{{ $loop->last ? '' : ' · ' }}@endforeach</nav>
    @foreach ($pages as $label => $text)
        <section id="{{ \Illuminate\Support\Str::slug($label) }}" class="bas-transcript-page">
            <h2 class="bas-meta mb-2">{{ $label }}</h2>
            <div class="bas-transcript">{{ trim($text) }}</div>
        </section>
    @endforeach
</x-app-layout>
