{{-- Free answers: Ibid asks, the student writes, Ibid assesses and asks the next question in the same reply. --}}
@php($n = 0)
@foreach ($discussion->timeline() as [$kind, $turn])
    @if ($kind === 'aside')
        @include('discussions.aside-turn')
        @continue
    @endif
    @if ($kind === 'student')
        <div class="bas-msg is-me">
            <div class="bas-bubble bas-free-answer {{ $turn->isUnsure() ? 'is-unsure' : '' }}">{{ $turn->body }}</div>
        </div>
        @continue
    @endif

    @if ($kind === 'body')
        @php($verdict = $turns->filter(fn ($t) => $t->id < $turn->id && ! $t->aside)->last()?->verdict)
        @php($label = ['right' => 'Right', 'partly' => 'Partly', 'wrong' => 'Not quite', 'unsure' => "Let's look at it together"][$verdict] ?? 'Ibid')
        <div class="bas-msg is-bas">
            <div class="bas-bubble bas-feedback {{ ['right' => 'is-correct', 'partly' => 'is-partly', 'wrong' => 'is-wrong'][$verdict] ?? 'is-plain' }}">
                <div class="bas-who">{{ $label }}</div>
                <div class="bas-prose bas-math">{{ \App\Readings\Cite::text(\App\Bas\Tutor::plain($turn->body ?? ''), \App\Readings\Cite::forDiscussion($discussion)) }}</div>
                @include('discussions.citations', ['citations' => $turn->citations ?? [], 'author' => $author])
                @include('discussions.usage')
            </div>
        </div>
    @endif

    @if ($kind === 'question')
        @php($n++)
        <div class="bas-msg is-bas" id="q{{ $n }}">
            <div class="bas-bubble">
                <div class="bas-who">Question {{ $n }}{{ $turn->last_question ? ' (the last)' : '' }}</div>
                <div class="bas-prose bas-math">{{ $turn->question }}</div>
            </div>
        </div>
    @endif
@endforeach

@if ($discussion->openQuestion() && ! $discussion->isFinished() && ! $discussion->awaitingQuestion())
    {{-- One text box at a time: asking a question hides the answer box (its draft is kept) until the student goes back. --}}
    <div x-data="{ asking: false }" @bas-ask.window="asking = true" @bas-ask-done.window="asking = false" x-show="!asking">
    <form method="POST" action="{{ route('discussions.answer', $discussion) }}" data-bas-async
        class="bas-compose" x-data="basDraft(@js($discussion->draft ?? ''), @js(route('discussions.draft', $discussion)))" @submit="sending()">
        @csrf
        <div x-data="basCost(@js(route('discussions.cost', $discussion).'?n='.$turns->count()))" style="display: contents">
        <textarea name="answer" rows="4" x-model="text" required maxlength="{{ \App\Bas\Tutor::MAX_CHARS }}" aria-label="Your answer"
            placeholder="Your answer, in your own words. Take your time: what you write is saved as you go."
            @keydown.meta.enter.prevent="$el.form.requestSubmit()" @keydown.ctrl.enter.prevent="$el.form.requestSubmit()"></textarea>
        <div class="flex items-center justify-between gap-3">
            <span class="bas-meta"><span x-text="status()"></span> ⌘/Ctrl + Enter to send<span x-show="cost('answer')" x-text="' · ' + sizeAndCost('answer', text)"></span></span>
            <div class="flex items-center gap-2">
                @if ($discussion->canAskAside())
                    <button type="button" class="rp-btn" x-bind:disabled="busy" @click="$dispatch('bas-ask')">Ask a question</button>
                @endif
                <button type="submit" form="bas-dont-know" class="rp-btn" x-bind:disabled="busy" x-bind:title="cost('dont_know')">I don't know</button>
                <button type="submit" class="rp-btn rp-btn-solid" x-bind:disabled="busy || text.trim() === ''">Send</button>
            </div>
        </div>
        </div>
    </form>
    </div>
    <form method="POST" action="{{ route('discussions.answer', $discussion) }}" data-bas-async id="bas-dont-know" hidden>
        @csrf
        <input type="hidden" name="dont_know" value="1">
    </form>
@endif

@include('discussions.aside-form', ['inRow' => true])
