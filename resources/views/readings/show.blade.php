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

    <form method="POST" action="{{ route('discussions.store', $reading->slug) }}" class="bas-setup" x-data="{ busy: false, part: '{{ old('part', 'terms') }}' }" @submit="busy = true">
        @csrf
        @php($choices = [
            ['part', 'Part', \App\Bas\Tutor::PARTS, 'terms', [
                'terms' => "What the author means by their key words and distinctions.",
                'arguments' => "What the author is doing, step by step.",
                'discussion' => "You ask Ibid about the text; it answers from it, with the pages. No score.",
            ]],
            ['level', 'Level', \App\Bas\Tutor::LEVELS, 'easy', [
                'easy' => "What the text says.",
                'hard' => "How the pieces of the text fit together.",
            ]],
            ['mode', 'Answers', \App\Bas\Tutor::MODES, 'free', [
                'choice' => "Pick one of four answers.",
                'free' => "Write your own; Ibid assesses it against the text.",
            ]],
        ])
        @foreach ($choices as [$name, $legend, $options, $default, $hints])
            <fieldset class="bas-setup-row" @if ($name !== 'part') x-show="part !== 'discussion'" @endif>
                <legend class="bas-setup-label">{{ $legend }}</legend>
                <div class="bas-choices">
                    @foreach ($options as $value => $label)
                        <label class="bas-choice">
                            <input type="radio" name="{{ $name }}" value="{{ $value }}" @checked(old($name, $default) === $value)
                                @if ($name === 'part') x-model="part" @endif>
                            <span><strong>{{ $label }}</strong><small>{{ $hints[$value] ?? '' }}</small></span>
                        </label>
                    @endforeach
                </div>
            </fieldset>
        @endforeach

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

        <p class="bas-meta mb-4" x-show="part !== 'discussion'">Terms and Arguments go on until the text's terms or steps are covered (you can stop at any time), and every explanation points you to the page.</p>
        <p class="bas-meta mb-4" x-show="part === 'discussion'" x-cloak>Ask whatever you like about the text. Ibid answers from the text alone, quoting the passages, and says so when the text doesn't settle it.</p>
        <button type="submit" class="rp-btn rp-btn-solid" x-bind:disabled="busy">Start chat</button>
    </form>
</x-app-layout>
