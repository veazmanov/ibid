<x-app-layout :title="'Fix '.$text->title">
    @include('partials.breadcrumb', ['crumbs' => [route('texts.index') => 'Private', route('texts.show', $text) => $text->author.' ('.($text->year ?: 'n.d.').')', '' => 'Fix the text']])
    <h1 class="bas-h1">Fix the text</h1>
    @if ($text->stacks_id)<p class="bas-meta mb-2">From your Stacks library, kept in step with it: fix the text in Stacks, where changes here would be overwritten.</p>@endif
    <p class="bas-lede">Correct transcription errors or move page markers. Each page starts with a line such as <code>=== p. 12 ===</code>; keep those lines.</p>
    <form method="POST" action="{{ route('texts.update', $text) }}" x-data="{ busy: false }" @submit="busy = true">
        @csrf @method('PUT')
        <div class="grid gap-3 sm:grid-cols-[1fr_2fr_6rem]">
            <div><label class="bas-who" for="author">Author</label><input id="author" name="author" value="{{ old('author', $text->author) }}" required maxlength="200" class="rp-input w-full"></div>
            <div><label class="bas-who" for="title">Title</label><input id="title" name="title" value="{{ old('title', $text->title) }}" required maxlength="300" class="rp-input w-full"></div>
            <div><label class="bas-who" for="year">Year</label><input id="year" name="year" value="{{ old('year', $text->year) }}" maxlength="20" class="rp-input w-full"></div>
        </div>
        <label class="bas-who mt-4 block" for="reference">Full reference <span class="bas-meta">(optional)</span></label>
        <input id="reference" name="reference" value="{{ old('reference', $text->reference) }}" maxlength="1000" class="rp-input w-full">
        <label class="bas-who mt-4 block" for="body">Text</label>
        <textarea id="body" name="body" rows="30" class="rp-input w-full bas-text-edit" spellcheck="false">{{ old('body', $body) }}</textarea>
        @error('body')<p class="rp-error">{{ $message }}</p>@enderror
        <div class="flex gap-3 mt-3">
            <button type="submit" class="rp-btn rp-btn-solid" x-bind:disabled="busy">Save</button>
            <a href="{{ route('texts.show', $text) }}" class="rp-btn">Cancel</a>
        </div>
    </form>
</x-app-layout>
