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
        @php($tokensUrl = route('readings.tokens', $reading->slug))
        <div x-data="basTokens(@js($tokensUrl.'?model='.$chosen))"
            @bas-model.window="tModel = $event.detail; load(@js($tokensUrl) + '?model=' + tModel + '&attach=' + tAttach + '&excerpt=' + tPart)"
            @bas-part.window="tPart = $event.detail; load(@js($tokensUrl) + '?model=' + tModel + '&attach=' + tAttach + '&excerpt=' + tPart)"
            @bas-attach="tAttach = $event.detail; load(@js($tokensUrl) + '?model=' + tModel + '&attach=' + tAttach + '&excerpt=' + tPart)">

        {{-- All of it, or only some sections, pages or paragraphs: for questions, Find and the quizzes alike. --}}
        <div class="bas-part-row" x-data="basPart()">
            <span class="bas-meta">Ask about:</span>
            <input type="hidden" name="excerpt" x-bind:value="value">
            @include('partials.part-picker', ['partsUrl' => \Illuminate\Support\Js::from(route('readings.parts', $reading->slug))])
        </div>
        @error('excerpt')<p class="rp-error mb-2">{{ $message }}</p>@enderror
        <div class="bas-ways">
            <button type="button" class="bas-way" x-bind:class="mode === 'find' && 'is-active'" x-bind:disabled="busy"
                @click="mode = 'find'; $nextTick(() => $refs.text.focus())"
                title="Calls a small model ({{ \App\Bas\Tutor::modelLabel(config('bas.anthropic.find_model')) }}) which only finds the requisite bits in the text, with no commentary."><span class="inline-flex items-center gap-1.5">@include('partials.find-icon') Find a passage</span><span class="bas-way-tokens" x-text="tokens('find')"></span></button>
            <button type="button" class="bas-way" x-bind:class="mode === 'ask' && 'is-active'" x-bind:disabled="busy"
                @click="mode = 'ask'; $nextTick(() => $refs.text.focus())">Ask a question<span class="bas-way-tokens" x-text="tokens('ask')"></span></button>
            <button type="button" class="bas-way" x-bind:disabled="busy"
                @click="mode = null; part = 'terms'; $nextTick(() => $el.form.requestSubmit())">Quiz (factual)<span class="bas-way-tokens" x-text="tokens('terms')"></span></button>
            <button type="button" class="bas-way" x-bind:disabled="busy"
                @click="mode = null; part = 'arguments'; $nextTick(() => $el.form.requestSubmit())">Quiz (conceptual)<span class="bas-way-tokens" x-text="tokens('arguments')"></span></button>
        </div>

        <div class="bas-compose bas-start mt-4" x-show="mode" x-cloak x-data="basAttach(@js($attachable))">
            <template x-for="p in picked" :key="p.slug"><input type="hidden" name="attach[]" x-bind:value="p.slug"></template>
            <div x-show="picked.length" class="mb-1 flex flex-wrap gap-1"><template x-for="p in picked" :key="p.slug"><span class="bas-chip">@include('partials.clip-icon') <span x-text="p.label + ' · ' + p.collection"></span><button type="button" @click="remove(p)" x-bind:aria-label="'Remove ' + p.label">×</button></span></template></div>
            <textarea name="question" rows="3" x-model="text" x-ref="text" maxlength="{{ \App\Bas\Tutor::MAX_CHARS }}" aria-label="Your question about the text"
                x-bind:disabled="!mode"
                x-bind:placeholder="mode === 'find' ? 'What should Ibid find in the text?' : 'Ask Ibid anything about this text…'"
                @keydown.meta.enter.prevent="text.trim() && $refs.send.click()" @keydown.ctrl.enter.prevent="text.trim() && $refs.send.click()"></textarea>
            <div class="flex items-center justify-end gap-3">
                @if ($attachable)
                    <button type="button" class="bas-link bas-clip mr-auto" x-show="picked.length < max" @click="show()" title="Attach up to five other readings to compare with this one">@include('partials.clip-icon') Attach a reading</button>
                @endif
                <span class="bas-meta" x-show="draftState" x-text="draftState" title="Your question is kept as you type, so you can come back to it later"></span>
                <span class="bas-meta" x-text="tokens(mode === 'find' ? 'find' : 'ask', text)"></span>
                <button type="button" x-ref="send" class="rp-btn rp-btn-solid" x-bind:disabled="busy || text.trim() === ''"
                    @click="part = mode === 'find' ? 'find' : 'discussion'; $nextTick(() => $el.form.requestSubmit())"
                    x-text="mode === 'find' ? 'Find' : 'Ask'">Ask</button>
            </div>
            @include('partials.attach-picker')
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
