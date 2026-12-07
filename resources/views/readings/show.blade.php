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

    {{-- One choice up front, the model; then straight into a free discussion, or one of the two quizzes (Easy, free answers). --}}
    <form method="POST" action="{{ route('discussions.store', $reading->slug) }}" class="bas-setup" x-data="{ busy: false, text: @js(old('question', '')) }" @submit="setTimeout(() => busy = true)">
        {{-- Disable the buttons only after the browser has read which one was pressed: a disabled button is left out of the form, and its part with it. --}}
        @csrf
        <input type="hidden" name="level" value="easy">
        <input type="hidden" name="mode" value="free">

        @php($lastModel = auth()->user()->discussions()->latest('id')->value('model'))
        @php($models = \App\Bas\Tutor::models())
        <fieldset class="bas-setup-row">
            <legend class="bas-setup-label">Model</legend>
            <div class="bas-choices">
                @foreach ($models as $id => $m)
                    <label class="bas-choice">
                        <input type="radio" name="model" value="{{ $id }}" @checked(old('model', isset($models[$lastModel]) ? $lastModel : config('bas.anthropic.model')) === $id)>
                        <span><strong>{{ $m['label'] }}</strong><small>{{ $m['blurb'] }} About ${{ number_format($m['question_estimate'], 2) }} per question (${{ rtrim(rtrim(number_format($m['prices']['input'], 2), '0'), '.') }} / ${{ rtrim(rtrim(number_format($m['prices']['output'], 2), '0'), '.') }} per million tokens in / out).</small></span>
                    </label>
                @endforeach
            </div>
        </fieldset>

        <div class="bas-compose bas-start">
            <div class="bas-suggestions">
                <button type="submit" name="part" value="terms" class="bas-suggestion" x-bind:disabled="busy">Quiz me on the key terms</button>
                <button type="submit" name="part" value="arguments" class="bas-suggestion" x-bind:disabled="busy">Quiz me on the main arguments</button>
            </div>
            <textarea name="question" rows="3" x-model="text" maxlength="5000" aria-label="Your question about the text" autofocus
                placeholder="Ask Ibid anything about this text…"
                @keydown.meta.enter.prevent="text.trim() && $el.form.requestSubmit($refs.ask)" @keydown.ctrl.enter.prevent="text.trim() && $el.form.requestSubmit($refs.ask)"></textarea>
            <div class="flex items-center justify-between gap-3">
                <span class="bas-meta">Ibid answers from the text alone, with the pages. ⌘/Ctrl + Enter to send</span>
                <div class="flex items-center gap-2">
                    <button type="submit" name="part" value="find" class="rp-btn" x-bind:disabled="busy || text.trim() === ''"
                        title="Calls a small model ({{ \App\Bas\Tutor::modelLabel(config('bas.anthropic.find_model')) }}) which only finds the requisite bits in the text, with no commentary.">@include('partials.find-icon') Find</button>
                    <button type="submit" name="part" value="discussion" x-ref="ask" class="rp-btn rp-btn-solid" x-bind:disabled="busy || text.trim() === ''">Ask</button>
                </div>
            </div>
        </div>
        @error('question')<p class="rp-error mt-1">{{ $message }}</p>@enderror
        <p class="bas-meta mt-4">The quizzes ask until the text's key terms or steps are covered; you answer in your own words, and every explanation points you to the page. You can stop at any time.</p>
    </form>
</x-app-layout>
