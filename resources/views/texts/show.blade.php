<x-app-layout :title="$text->author.', '.$text->title">
    @include('partials.breadcrumb', ['crumbs' => [route('texts.index') => 'Private', '' => $text->author.' ('.($text->year ?: 'n.d.').')']])
    <h1 class="bas-h1">{{ $text->author }} ({{ $text->year ?: 'n.d.' }}), <em>{{ $text->title }}</em></h1>
    @if ($text->stacks_id)<p class="bas-meta mb-2">From your Stacks library, kept in step with it: fix the text in Stacks, where changes here would be overwritten.</p>@endif
    <div class="bas-ref mb-2">{!! preg_replace('/\*(.+?)\*/', '<em>$1</em>', e($text->referenceText())) !!} <span class="bas-meta">{{ $reading->pageRange() }}</span></div>
    <div class="bas-meta mb-2" title="The Chicago short note, for every note after the first">Short note: {!! $reading->shortHtml() !!}</div>
    <p class="bas-meta mb-6">Your own transcription · private to you · {{ count($pages) }} {{ str_starts_with(array_key_first($pages) ?? '', '§') ? 'numbered paragraphs' : 'pages' }} · {{ number_format($text->bytes / 1024) }} KB</p>

    @include('partials.transcription-warning', ['own' => true])
    @if (session('status'))<div class="rp-flash mb-6">{{ session('status') }}</div>@endif

    <div class="flex flex-wrap gap-3 mb-8">
        <a href="{{ route('home', ['attach' => $text->slug()]) }}" class="rp-btn rp-btn-solid">Chat about this text</a>
        <a href="{{ route('texts.edit', $text) }}" class="rp-btn">Fix the text</a>
        <form method="POST" action="{{ route('texts.destroy', $text) }}" onsubmit="return confirm('Delete this text? This can\'t be undone.')">
            @csrf @method('DELETE')
            <button type="submit" class="rp-btn">Delete</button>
        </form>
    </div>

    @php($sections = $reading->sections())
    @if ($sections)
        <h2 class="bas-h2">Chapters</h2>
        <p class="bas-meta mb-3">In a chat about this text, choose “only a part” to pick one or more of these.</p>
        <ol class="mb-8" style="list-style: decimal; padding-left: 1.5rem">
            @foreach ($sections as $s)
                <li>{{ $s['title'] !== '' ? $s['title'] : $s['name'] }} <span class="bas-meta">{{ \App\Readings\Excerpt::span($reading, [$s['from'], $s['to']]) }}</span></li>
            @endforeach
        </ol>
    @endif

    <h2 class="bas-h2">How it was split</h2>
    <p class="bas-meta mb-3">Check that the pages start where the printed pages do; if not, fix the markers in the text.</p>
    <div class="bas-pages">
        @foreach (array_slice($pages, 0, 3, true) as $label => $body)
            <section class="mb-4"><div class="bas-who">{{ $label }}</div><p class="bas-meta" style="white-space: pre-line">{{ \Illuminate\Support\Str::limit($body, 400) }}</p></section>
        @endforeach
        @if (count($pages) > 3)<p class="bas-meta">… and {{ count($pages) - 3 }} more, to {{ array_key_last($pages) }}.</p>@endif
    </div>
</x-app-layout>
