<x-app-layout title="Ibid">
    @include('partials.home-tabs')
    <div class="bas-greeting-home">@include('partials.greeting')</div>

    @include('partials.credit', ['user' => auth()->user()])
    @if (session('status'))
        <div class="rp-flash mb-4">{{ session('status') }}</div>
    @endif

    {{-- A new chat. Without a reading Ibid answers from general knowledge; attach one (the first is the chat's reading) to ask about a text, find passages or take a quiz. --}}
    @php($lastModel = auth()->user()->discussions()->latest('id')->value('model'))
    @php($models = \App\Bas\Tutor::models())
    @php($chosen = old('model', isset($models[$lastModel]) ? $lastModel : config('bas.anthropic.model')))
    @php($costUrl = route('discussions.start-cost'))
    <form method="POST" action="{{ route('discussions.start') }}"
        x-data="{ busy: false, part: 'discussion', text: @js(old('question', auth()->user()->draft('new'))), tModel: @js($chosen), tAttach: '', tPart: '', draftState: '' }" @submit="busy = true; $dispatch('bas-sent')"
        x-init="basKeepDraft($data, @js(route('drafts.update', 'new')))">
        @csrf
        <input type="hidden" name="part" x-bind:value="part">
        <div x-data="basCost(@js($costUrl.'?model='.$chosen))"
            @bas-model.window="tModel = $event.detail; load(@js($costUrl) + '?model=' + tModel + '&attach=' + tAttach + '&excerpt=' + tPart)"
            @bas-part.window="tPart = $event.detail; load(@js($costUrl) + '?model=' + tModel + '&attach=' + tAttach + '&excerpt=' + tPart)"
            @bas-attach="tAttach = $event.detail; load(@js($costUrl) + '?model=' + tModel + '&attach=' + tAttach + '&excerpt=' + tPart)">
        <div class="bas-compose bas-start" x-data="basAttach(@js($attachable), null, {{ \App\Models\Discussion::MAX_ATTACHED + 1 }}, @js($picked))">
            <template x-for="p in picked" :key="p.slug"><input type="hidden" name="attach[]" x-bind:value="p.slug"></template>
            <div x-show="picked.length" x-cloak class="mb-1 flex flex-wrap gap-1"><template x-for="(p, i) in picked" :key="p.slug"><span class="bas-chip" x-bind:title="i === 0 ? 'The chat\'s reading' : 'Read alongside the first'">@include('partials.clip-icon') <span x-text="p.label + ' · ' + p.collection"></span><button type="button" @click="remove(p)" x-bind:aria-label="'Remove ' + p.label">×</button></span></template></div>
            <template x-if="file"><span><input type="hidden" name="file_name" x-bind:value="file.name"><textarea name="file_text" class="hidden" x-bind:value="file.text"></textarea></span></template>
            <div x-show="file" x-cloak class="mb-1"><span class="bas-chip" title="Instructions or context for this chat only">@include('partials.clip-icon') <span x-text="file ? file.name : ''"></span> <span class="bas-meta">your file</span><button type="button" @click="removeFile()" aria-label="Remove your file">×</button></span></div>
            <div class="bas-part-row" x-show="picked.length" x-cloak x-data="{ first: '' }">
                <div class="w-full" x-data="basPart()" @bas-attach.window="if ($event.detail.split(',')[0] !== first) { first = $event.detail.split(',')[0]; reset(); }">
                    <input type="hidden" name="excerpt" x-bind:value="value">
                    @include('partials.part-picker', ['partsUrl' => "'".url('/readings')."/' + picked[0].slug + '/parts'", 'compact' => true])
                </div>
            </div>
            <textarea name="question" rows="4" x-model="text" maxlength="{{ \App\Bas\Tutor::MAX_CHARS }}" aria-label="Your question" autofocus
                x-bind:placeholder="picked.length ? 'Ask Ibid about ' + picked[0].label + '…' : 'Ask Ibid anything, or attach a reading to ask about a text…'"
                @keydown.meta.enter.prevent="text.trim() && $refs.ask.click()" @keydown.ctrl.enter.prevent="text.trim() && $refs.ask.click()"></textarea>
            <div class="flex items-center justify-end gap-3 flex-wrap">
                <button type="button" class="bas-link bas-clip mr-auto" @click="show()" title="Attach a reading: Ibid then answers from the text, with pages. Or add a .txt file with instructions or context.">@include('partials.clip-icon') Attach a reading or file</button>
                <span class="bas-meta" x-show="draftState" x-text="draftState" title="Your question is kept as you type, so you can come back to it later"></span>
                <span class="bas-meta" x-text="sizeAndCost('ask', text, file)"></span>
                <button type="button" class="rp-btn" x-show="picked.length" x-cloak x-bind:disabled="busy || text.trim() === ''"
                    title="Calls a small model ({{ \App\Bas\Tutor::modelLabel(config('bas.anthropic.find_model')) }}) which only finds the requisite bits in the text, with no commentary."
                    @click="part = 'find'; $nextTick(() => $el.form.requestSubmit())">@include('partials.find-icon') Find</button>
                <button type="button" x-ref="ask" class="rp-btn rp-btn-solid" x-bind:disabled="busy || text.trim() === ''"
                    @click="part = 'discussion'; $nextTick(() => $el.form.requestSubmit())">Ask</button>
            </div>
            {{-- With a reading attached, the quizzes on it. --}}
            <div class="bas-quiz-row" x-show="picked.length" x-cloak>
                <span class="bas-meta">Or quiz yourself on <span x-text="picked[0] && picked[0].label"></span>:</span>
                <button type="button" class="rp-btn" x-bind:disabled="busy" @click="part = 'terms'; $nextTick(() => $el.form.requestSubmit())">Quiz (factual)</button>
                <button type="button" class="rp-btn" x-bind:disabled="busy" @click="part = 'arguments'; $nextTick(() => $el.form.requestSubmit())">Quiz (conceptual)</button>
            </div>
            @include('partials.attach-picker', ['pickerIntro' => 'The first reading you attach is the one the chat is about; add up to five more to read alongside it. Each one makes every question cost more.'])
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
</x-app-layout>
