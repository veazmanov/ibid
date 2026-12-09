<x-app-layout :title="$reading->author.' ('.$reading->year.')'">
    @include('partials.breadcrumb', ['crumbs' => [
        route('home') => 'Courses',
        route('courses.show', $reading->course) => $course['title'] ?? $reading->course,
        '' => $reading->author.' ('.$reading->year.')',
    ]])
    <p class="bas-meta mb-2">Week {{ $reading->week }}: {{ $reading->weekTitle }}</p>
    <h1 class="bas-h1">{{ $reading->author }} ({{ $reading->year }}), <em>{{ $reading->title }}</em></h1>
    <div class="bas-ref {{ $reading->note ? 'mb-2' : 'mb-6' }}">{!! $reading->apaHtml() !!} <span class="bas-meta">{{ $reading->pageRange() }}</span></div>
    @if ($reading->note)
        <p class="bas-meta mb-6">{{ $reading->note }}</p>
    @endif

    @include('partials.credit', ['user' => auth()->user()])

    {{-- Four ways in. The quizzes start at once (Easy, free answers); Find and Ask first open a text box. --}}
    @php($lastModel = auth()->user()->discussions()->latest('id')->value('model'))
    @php($models = \App\Bas\Tutor::models())
    @php($chosen = old('model', isset($models[$lastModel]) ? $lastModel : config('bas.anthropic.model')))
    <form method="POST" action="{{ route('discussions.store', $reading->slug) }}" class="bas-setup"
        x-data="{ busy: false, mode: @js(old('question') ? (old('part') === 'find' ? 'find' : 'ask') : null), part: '', text: @js(old('question', '')) }"
        @submit="busy = true">
        @csrf
        <input type="hidden" name="level" value="easy">
        <input type="hidden" name="mode" value="free">
        <input type="hidden" name="part" x-bind:value="part">
        @php($tokensUrl = route('readings.tokens', $reading->slug))
        <div x-data="basTokens(@js($tokensUrl.'?model='.$chosen))" @bas-model.window="load(@js($tokensUrl).'?model=' + $event.detail)">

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

        <div class="bas-compose bas-start mt-4" x-show="mode" x-cloak>
            <textarea name="question" rows="3" x-model="text" x-ref="text" maxlength="5000" aria-label="Your question about the text"
                x-bind:disabled="!mode"
                x-bind:placeholder="mode === 'find' ? 'What should Ibid find in the text?' : 'Ask Ibid anything about this text…'"
                @keydown.meta.enter.prevent="text.trim() && $refs.send.click()" @keydown.ctrl.enter.prevent="text.trim() && $refs.send.click()"></textarea>
            <div class="flex items-center justify-end gap-3">
                <span class="bas-meta" x-text="tokens(mode === 'find' ? 'find' : 'ask', text)"></span>
                <button type="button" x-ref="send" class="rp-btn rp-btn-solid" x-bind:disabled="busy || text.trim() === ''"
                    @click="part = mode === 'find' ? 'find' : 'discussion'; $nextTick(() => $el.form.requestSubmit())"
                    x-text="mode === 'find' ? 'Find' : 'Ask'">Ask</button>
            </div>
        </div>
        </div>
        @error('question')<p class="rp-error mt-1">{{ $message }}</p>@enderror

        <label class="bas-model-pick bas-meta mt-6">
            Model
            <select name="model" class="bas-model-select" @change="$dispatch('bas-model', $event.target.value)">
                @foreach ($models as $id => $m)
                    <option value="{{ $id }}" @selected($chosen === $id)>{{ $m['label'] }}, about ${{ number_format($m['question_estimate'], 2) }} per question</option>
                @endforeach
            </select>
        </label>
    </form>
</x-app-layout>
