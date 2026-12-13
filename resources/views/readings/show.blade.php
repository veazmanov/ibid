<x-app-layout :title="$reading->author.' ('.$reading->year.')'">
    @include('partials.breadcrumb', ['crumbs' => [
        route('library') => 'Library',
        route('courses.show', $courseSlug) => $course['title'] ?? $courseSlug,
        '' => $reading->author.' ('.$reading->year.')',
    ]])
    @unless ($course['flat'] ?? false)<p class="bas-meta mb-2">{{ ($course['catalogue'] ?? false) ? '' : "Week {$reading->week}: " }}{{ $reading->weekTitle }}</p>@endunless
    <h1 class="bas-h1">{{ $reading->author }} ({{ $reading->year }}), <em>{{ $reading->title }}</em></h1>
    @php($style = \App\Readings\Cite::style($courseSlug))
    <div class="bas-ref mb-1">{!! $reading->referenceHtml($style) !!} <span class="bas-meta">{{ \App\Readings\Cite::page($reading->pageRange(), $style) }}</span></div>
    <div class="bas-meta {{ $reading->note ? 'mb-2' : 'mb-6' }}" title="The Chicago short note, for every note after the first">Short note: {!! $reading->shortHtml() !!}</div>
    @if ($reading->note)
        <p class="bas-meta mb-6">{{ $reading->note }}</p>
    @endif

    @if ($reading->transcriptionOpenTo(auth()->user()))
        <p class="mb-4"><a href="{{ route('readings.text', $reading->slug) }}" class="bas-link" title="{{ $reading->publicDomain ? 'In the public domain: open to every reader' : 'Only you can see this' }}">Read the transcription</a></p>
    @endif
    @if ($reading->isAvailable())@include('partials.transcription-warning')@endif
    @include('partials.credit', ['user' => auth()->user()])

    @if (session('status'))
        <div class="rp-flash mb-4">{{ session('status') }}</div>
    @endif

    {{-- Four ways in. The quizzes start at once (Easy, free answers); Find and Ask first open a text box. --}}
    @php($lastModel = auth()->user()->discussions()->latest('id')->value('model'))
    @php($models = \App\Bas\Tutor::models())
    @php($chosen = old('model', isset($models[$lastModel]) ? $lastModel : config('bas.anthropic.model')))
    <form method="POST" action="{{ route('discussions.store', $reading->slug) }}" class="bas-setup"
        x-data="{ busy: false, mode: @js(old('question') ? (old('part') === 'find' ? 'find' : 'ask') : (auth()->user()->draft('reading:'.$reading->slug) !== '' ? 'ask' : null)), part: '', text: @js(old('question', auth()->user()->draft('reading:'.$reading->slug))), tModel: @js($chosen), tAttach: '', tPart: '', draftState: '' }"
        x-init="basKeepDraft($data, @js(route('drafts.update', 'reading:'.$reading->slug)))"
        @submit="busy = true; $dispatch('bas-sent')">
        @csrf
        <input type="hidden" name="level" value="easy">
        <input type="hidden" name="mode" value="free">
        <input type="hidden" name="part" x-bind:value="part">
        @php($costUrl = route('readings.cost', $reading->slug))
        <div x-data="basCost(@js($costUrl.'?model='.$chosen))"
            @bas-model.window="tModel = $event.detail; load(@js($costUrl) + '?model=' + tModel + '&attach=' + tAttach + '&excerpt=' + tPart)"
            @bas-part.window="tPart = $event.detail; load(@js($costUrl) + '?model=' + tModel + '&attach=' + tAttach + '&excerpt=' + tPart)"
            @bas-attach="tAttach = $event.detail; load(@js($costUrl) + '?model=' + tModel + '&attach=' + tAttach + '&excerpt=' + tPart)">

        {{-- All of it, or only some sections, pages or paragraphs: for questions, Find and the quizzes alike. --}}
        @php($hasSections = $reading->sections() !== [])
        <div x-data="basPart({ parts: @js($hasSections ? app(\App\Http\Controllers\ReadingController::class)->partsOf($reading) : null) })">
        <input type="hidden" name="excerpt" x-bind:value="value">
        @if ($hasSections)
            @include('readings.contents')
        @else
            <div class="bas-part-row">
                @include('partials.part-picker', ['partsUrl' => \Illuminate\Support\Js::from(route('readings.parts', $reading->slug)),
                    'hint' => 'Pick the '.(str_contains($reading->pageRange(), '§') ? 'paragraphs' : 'pages')])
            </div>
        @endif
        @error('excerpt')<p class="rp-error mb-2">{{ $message }}</p>@enderror
        @if ($hasSections)<p class="font-semibold mb-2">Now choose what to do with <span x-text="label || 'the whole text'">the whole text</span> <span class="bas-meta font-normal" x-show="size('ask')" x-text="'(' + size('ask') + ')'"></span></p>@endif
        <div class="bas-ways">
            <button type="button" class="bas-way" x-bind:class="mode === 'find' && 'is-active'" x-bind:disabled="busy"
                @click="mode = 'find'; basFocus('bas-question')"
                title="Calls a small model ({{ \App\Bas\Tutor::modelLabel(config('bas.anthropic.find_model')) }}) which only finds the requisite bits in the text, with no commentary."><span class="inline-flex items-center gap-1.5">@include('partials.find-icon') Find a passage</span><span class="bas-way-cost" x-text="cost('find')"></span></button>
            <button type="button" class="bas-way" x-bind:class="mode === 'ask' && 'is-active'" x-bind:disabled="busy"
                @click="mode = 'ask'; basFocus('bas-question')">Ask a question<span class="bas-way-cost" x-text="cost('ask')"></span></button>
            <button type="button" class="bas-way" x-bind:disabled="busy"
                @click="mode = null; part = 'terms'; $nextTick(() => $el.form.requestSubmit())">Quiz (factual)<span class="bas-way-cost" x-text="cost('terms')"></span></button>
            <button type="button" class="bas-way" x-bind:disabled="busy"
                @click="mode = null; part = 'arguments'; $nextTick(() => $el.form.requestSubmit())">Quiz (conceptual)<span class="bas-way-cost" x-text="cost('arguments')"></span></button>
        </div>

        <div class="bas-compose bas-start mt-4" x-show="mode" x-cloak x-data="basAttach(@js($attachable))">
            <template x-for="p in picked" :key="p.slug"><input type="hidden" name="attach[]" x-bind:value="p.slug"></template>
            <div x-show="picked.length" class="mb-1 flex flex-wrap gap-1"><template x-for="p in picked" :key="p.slug"><span class="bas-chip">@include('partials.clip-icon') <span x-text="p.label + ' · ' + p.collection"></span><button type="button" @click="remove(p)" x-bind:aria-label="'Remove ' + p.label">×</button></span></template></div>
            <template x-if="file"><span><input type="hidden" name="file_name" x-bind:value="file.name"><textarea name="file_text" class="hidden" x-bind:value="file.text"></textarea></span></template>
            <div x-show="file" x-cloak class="mb-1"><span class="bas-chip" title="Instructions or context for this chat only">@include('partials.clip-icon') <span x-text="file ? file.name : ''"></span> <span class="bas-meta">your file</span><button type="button" @click="removeFile()" aria-label="Remove your file">×</button></span></div>
            <textarea id="bas-question" name="question" rows="3" x-model="text" x-ref="text" maxlength="{{ \App\Bas\Tutor::MAX_CHARS }}" aria-label="Your question about the text"
                x-bind:disabled="!mode"
                x-bind:placeholder="mode === 'find' ? 'What should Ibid find in the text?' : (label ? 'Ask Ibid about ' + label + '…' : 'Ask Ibid anything about this text…')"
                @keydown.meta.enter.prevent="text.trim() && $refs.send.click()" @keydown.ctrl.enter.prevent="text.trim() && $refs.send.click()"></textarea>
            <div class="flex items-center justify-end gap-3">
                <button type="button" class="bas-link bas-clip mr-auto" @click="show()" title="Attach up to five other readings to compare with this one, or a .txt file with instructions or context">@include('partials.clip-icon') Attach a reading or file</button>
                <span class="bas-meta" x-show="draftState" x-text="draftState" title="Your question is kept as you type, so you can come back to it later"></span>
                <span class="bas-meta" x-text="mode === 'find' ? sizeAndCost('find', text) : sizeAndCost('ask', text, file)"></span>
                <button type="button" x-ref="send" class="rp-btn rp-btn-solid" x-bind:disabled="busy || text.trim() === ''"
                    @click="part = mode === 'find' ? 'find' : 'discussion'; $nextTick(() => $el.form.requestSubmit())"
                    x-text="mode === 'find' ? 'Find' : 'Ask'">Ask</button>
            </div>
            @include('partials.attach-picker')
        </div>
        </div>
        </div>
        @error('question')<p class="rp-error mt-1">{{ $message }}</p>@enderror
        @error('attach')<p class="rp-error mt-1">{{ $message }}</p>@enderror

        <label class="bas-model-pick bas-meta mt-6">
            Model
            <select name="model" class="bas-model-select" @change="$dispatch('bas-model', $event.target.value)">
                @foreach ($models as $id => $m)
                    <option value="{{ $id }}" @selected($chosen === $id)>{{ $m['label'] }}</option>
                @endforeach
            </select>
        </label>
    </form>

    {{-- This reading's chats, newest first; and chats elsewhere that attached it. --}}
    @if ($chats->isNotEmpty())
        <section class="bas-chats">
            <h2 class="bas-h2">Your chats on this reading</h2>
            @foreach ($chats as $d)
                @include('readings.chat', ['d' => $d])
            @endforeach
        </section>
    @endif
    @if ($mentioned->isNotEmpty())
        <section class="bas-chats">
            <h2 class="bas-h2">Mentioned in</h2>
            @foreach ($mentioned as $d)
                @include('readings.chat', ['d' => $d, 'main' => true])
            @endforeach
        </section>
    @endif
</x-app-layout>
