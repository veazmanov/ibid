<x-app-layout title="Private">
    @include('partials.breadcrumb', ['crumbs' => [route('library') => 'Library', '' => 'Private']])
    <h1 class="bas-h1">Private</h1>
    <p class="bas-lede">Your own collection, seen only by you. Add a reading that isn't in the library by uploading your full transcription as a .txt file: up to {{ \App\Models\UserText::MAX_PER_USER }} texts of up to 1 MB each (about 15,000 lines). Group your readings with tags.</p>

    @if (session('status'))<div class="rp-flash mb-6">{{ session('status') }}</div>@endif

    @if ($papers->isNotEmpty())
        <ul class="space-y-3 mb-3">
            @foreach ($papers as $reading)
                <li class="bas-reading is-clickable">
                    <div class="bas-ref">{!! $reading->referenceHtml(\App\Readings\Cite::style($reading->course)) !!}@include('partials.tags', ['slug' => $reading->slug])</div>
                    <div class="bas-reading-action">
                        <a class="bas-card-link" href="{{ route('readings.show', $reading->slug) }}" aria-label="Open {{ $reading->author }} ({{ $reading->year }})"></a>
                        <span class="bas-meta">{{ \App\Readings\Cite::page($reading->pageRange(), \App\Readings\Cite::style($reading->course)) }} ›</span>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
    @if ($texts->isNotEmpty())
        <ul class="space-y-3 mb-10">
            @foreach ($texts as $t)
                <li class="bas-reading is-clickable">
                    <div class="bas-ref">{!! preg_replace('/\*(.+?)\*/', '<em>$1</em>', e($t->referenceText())) !!}@include('partials.tags', ['slug' => $t->slug()])</div>
                    <div class="bas-reading-action">
                        <a class="bas-card-link" href="{{ route('texts.show', $t) }}" aria-label="Open {{ $t->title }}"></a>
                        <span class="bas-meta">{{ number_format($t->bytes / 1024) }} KB ›</span>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif

    @if ($texts->count() < \App\Models\UserText::MAX_PER_USER)
    <h2 class="bas-h2" id="add">Add a text</h2>
    @if ($chat)<p class="bas-meta mb-3">It will be attached to your chat “{{ $chat->title() }}” once it's added.</p>@endif
    <form method="POST" action="{{ route('texts.store') }}" enctype="multipart/form-data" class="bas-text-form" x-data="{ busy: false, pages: @js(old('pages', 'auto')) }" @submit="busy = true">
        @csrf
        @if ($chat)<input type="hidden" name="chat" value="{{ $chat->id }}">@endif
        <label class="bas-who" for="file">The full transcription (.txt)</label>
        <input id="file" name="file" type="file" accept=".txt,text/plain" required class="rp-input">
        @error('file')<p class="rp-error">{{ $message }}</p>@enderror

        <div class="grid gap-3 sm:grid-cols-[1fr_2fr_6rem] mt-4">
            <div><label class="bas-who" for="author">Author</label><input id="author" name="author" value="{{ old('author') }}" required maxlength="200" class="rp-input w-full" placeholder="Grafton"></div>
            <div><label class="bas-who" for="title">Title</label><input id="title" name="title" value="{{ old('title') }}" required maxlength="300" class="rp-input w-full" placeholder="The footnote: A curious history"></div>
            <div><label class="bas-who" for="year">Year</label><input id="year" name="year" value="{{ old('year') }}" maxlength="20" class="rp-input w-full" placeholder="1997"></div>
        </div>
        <label class="bas-who mt-4 block" for="reference">Full reference <span class="bas-meta">(optional; *asterisks* for italics)</span></label>
        <input id="reference" name="reference" value="{{ old('reference') }}" maxlength="1000" class="rp-input w-full" placeholder="Grafton, A. (1997). *The footnote: A curious history*. Harvard University Press.">

        <fieldset class="mt-5">
            <legend class="bas-who">Pages</legend>
            <p class="bas-meta mb-2">Ibid cites by page, so every text is split into pages, each starting with a line such as <code>=== p. 12 ===</code>. If yours has none, Ibid can split it for you.</p>
            @foreach (\App\Readings\Paginator::MODES as $key => $label)
                <label class="flex gap-2 items-start mb-1"><input type="radio" name="pages" value="{{ $key }}" x-model="pages"> <span>{{ $label }}</span></label>
            @endforeach
            <label class="bas-meta mt-2 flex items-center gap-2" x-show="pages === 'breaks'">First page number <input name="first_page" type="number" min="0" value="{{ old('first_page', 1) }}" class="rp-input" style="width: 6rem"></label>
        </fieldset>

        <p class="bas-meta mt-4">Only upload texts you're entitled to use for your own study. You can check and correct the text after it's added.</p>
        <button type="submit" class="rp-btn rp-btn-solid mt-3" x-bind:disabled="busy">Add the text</button>
    </form>
    @endif
</x-app-layout>
