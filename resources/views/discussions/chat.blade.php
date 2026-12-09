{{-- The conversation, rendered on page load and re-rendered by the page after each answer or question. --}}
@php($turns = $discussion->turns->values())
@php($n = 0)
@php($pages = array_keys($discussion->reading()?->pages() ?? []))
@php($author = $discussion->reading()?->author)
@php($textSlug = $discussion->reading_slug)

<div class="bas-chat" id="bas-chat" data-pending="{{ $discussion->awaitingQuestion() ? '1' : '0' }}">
    @if ($discussion->isOpenEnded())
        @include('discussions.chat-ask')
    @elseif ($discussion->isFree())
        @include('discussions.chat-free')
    @else
    @php($quiz = $discussion->quizTurns())
    @foreach ($quiz as $i => $turn)
        @continue($turn->role !== \App\Models\Turn::BAS)
        @php($n++)
        @php($answer = $quiz[$i + 1] ?? null)

        {{-- Asked on the side while this question was open: shown before it, so the question sits right above its answers. --}}
        @foreach ($turns->filter(fn ($t) => $t->aside && $t->id > $turn->id && ($answer === null || $t->id < $answer->id)) as $asideTurn)
            @include('discussions.aside-turn', ['turn' => $asideTurn])
        @endforeach
        {{-- Ibid asks --}}
        <div class="bas-msg is-bas" id="q{{ $n }}">
            <div class="bas-bubble">
                <div class="bas-who">Question {{ $n }}{{ $turn->last_question ? ' (the last)' : '' }}</div>
                <div class="bas-prose bas-math">{{ $turn->question }}</div>
                @include('discussions.usage')
            </div>
        </div>

        @if (empty($turn->options))
            {{-- Asked by the earlier free-text version of Ibid: no set answers to show. --}}
            @if ($answer?->body)
                <div class="bas-msg is-me"><div class="bas-bubble">{{ $answer->body }}</div></div>
            @endif
            <p class="bas-meta">This question is from an earlier version of Ibid and can't be answered here. Start a new part from the readings page.</p>
        @elseif ($answer === null && ! $discussion->isFinished() && $discussion->awaitingQuestion())
            {{-- Ibid is answering a question asked on the side; the answers come back after. --}}
        @elseif ($answer === null && ! $discussion->isFinished())
            {{-- Unanswered: the answers are quick replies. --}}
            <div class="bas-replies" x-data="{ busy: false }">
                @foreach ($turn->options as $k => $option)
                    <form method="POST" action="{{ route('discussions.answer', $discussion) }}" data-bas-async @submit="busy = true">
                        @csrf
                        <input type="hidden" name="choice" value="{{ $k }}">
                        <button type="submit" class="bas-option" x-bind:disabled="busy">
                            <span class="bas-letter">{{ chr(65 + $k) }}</span>
                            <span class="bas-math">{{ $option['text'] }}</span>
                        </button>
                    </form>
                @endforeach
                <form method="POST" action="{{ route('discussions.answer', $discussion) }}" data-bas-async @submit="busy = true">
                    @csrf
                    <input type="hidden" name="dont_know" value="1">
                    <button type="submit" class="bas-option bas-option-unsure" x-bind:disabled="busy">
                        <span class="bas-letter">?</span>
                        <span>I don't know</span>
                    </button>
                </form>
            </div>
        @elseif ($answer?->isUnsure())
            {{-- Not graded: no red mark, just the right answer and why. --}}
            @php($right = collect($turn->options)->search(fn ($o) => $o['correct']))
            <div class="bas-msg is-me">
                <div class="bas-bubble is-unsure">I don't know</div>
            </div>
            @if ($right !== false)
                <div class="bas-msg is-bas">
                    <div class="bas-bubble bas-feedback is-plain">
                        <div class="bas-who">{{ "Let's look at it together" }}</div>
                        <div class="bas-prose bas-math">The answer is {{ chr(65 + $right) }}: <em>{{ $turn->options[$right]['text'] }}</em></div>
                        <div class="bas-prose bas-math mt-2">{{ \App\Readings\Cite::text(\App\Bas\Tutor::plain($turn->options[$right]['feedback']), \App\Readings\Cite::forDiscussion($discussion)) }}</div>
                        @include('discussions.citations', ['citations' => $turn->options[$right]['citations'], 'author' => $author])
                    </div>
                </div>
            @endif
        @elseif ($answer !== null)
            @php($chosen = $turn->options[$answer->choice] ?? null)

            {{-- The student's pick --}}
            <div class="bas-msg is-me">
                <div class="bas-bubble"><span class="bas-letter">{{ chr(65 + $answer->choice) }}</span> <span class="bas-math">{{ $chosen['text'] ?? $answer->body }}</span></div>
            </div>

            {{-- Ibid explains --}}
            @php($right = collect($turn->options)->search(fn ($o) => $o['correct']))
            <div class="bas-msg is-bas">
                <div class="bas-bubble bas-feedback {{ $answer->correct ? 'is-correct' : 'is-wrong' }}">
                    <div class="bas-who">{{ $answer->correct ? 'Right' : 'Not quite' }}</div>
                    <div class="bas-prose bas-math">{{ \App\Readings\Cite::text(\App\Bas\Tutor::plain($chosen['feedback'] ?? ''), \App\Readings\Cite::forDiscussion($discussion)) }}</div>
                    @include('discussions.citations', ['citations' => $chosen['citations'] ?? [], 'author' => $author])

                    @if (! $answer->correct && $right !== false)
                        <div class="bas-who mt-4">The right answer: {{ chr(65 + $right) }}</div>
                        <div class="bas-prose bas-math"><em>{{ $turn->options[$right]['text'] }}</em></div>
                        <div class="bas-prose bas-math mt-2">{{ \App\Readings\Cite::text(\App\Bas\Tutor::plain($turn->options[$right]['feedback']), \App\Readings\Cite::forDiscussion($discussion)) }}</div>
                        @include('discussions.citations', ['citations' => $turn->options[$right]['citations'], 'author' => $author])
                    @endif
                </div>
            </div>
        @endif
    @endforeach
    @include('discussions.aside-form')
    @endif

    @if ($discussion->awaitingQuestion())
        {{-- Ibid is typing: the page asks for the next question and swaps it in. --}}
        <div class="bas-msg is-bas" id="bas-typing">
            <div class="bas-bubble bas-typing" aria-hidden="true"><span></span><span></span><span></span></div>
            @include('partials.thinking', ['pages' => $pages, 'kind' => $turns->last()?->find ? 'find' : ($discussion->isOpenEnded() || $discussion->asideWaiting() ? 'answer' : ($turns->isEmpty() ? 'first' : ($discussion->isFree() ? 'assess' : 'next')))])
        </div>
    @endif

    @if ($discussion->isFinished())
        @php($answered = $discussion->answers()->count())
        <div class="bas-msg is-bas" id="bas-end">
            <div class="bas-bubble">
                <div class="bas-prose">
                    @if ($discussion->isOpenEnded())
                        That's the end of this discussion.
                    @else
                    That's the end of this part. You got <strong>{{ $discussion->score() }} of {{ $answered }}</strong> right{{ $discussion->isFree() && $discussion->partlyCount() ? ', and '.$discussion->partlyCount().' partly' : '' }}.
                    @if ($unsure = $discussion->unsureCount())
                        You didn't know {{ $unsure === 1 ? 'one' : $unsure }} yet, which doesn't count against you.
                    @endif
                    @if ($pages = $discussion->pagesToReread())
                        Worth rereading: {{ implode(', ', array_map(fn ($p) => \App\Readings\Cite::page($p, \App\Readings\Cite::forDiscussion($discussion)), $pages)) }}.
                    @endif
                    @endif
                </div>
                <div class="mt-4 flex flex-wrap gap-3" x-data="{ busy: false }">
                    @foreach (\App\Bas\Tutor::PARTS as $part => $label)
                        <form method="POST" action="{{ route('discussions.store', $discussion->reading_slug) }}" @submit="busy = true">
                            @csrf
                            <input type="hidden" name="part" value="{{ $part }}">
                            <input type="hidden" name="level" value="{{ $discussion->level }}">
                            <input type="hidden" name="mode" value="{{ $discussion->isOpenEnded() ? 'free' : $discussion->mode }}">
                            <button type="submit" class="rp-btn {{ $part === $discussion->part ? '' : 'rp-btn-solid' }}" x-bind:disabled="busy">
                                @if ($part === 'discussion')
                                    {{ $part === $discussion->part ? 'Start a new discussion' : 'Ask a question' }}
                                @else
                                    {{ $part === $discussion->part ? 'New questions on '.strtolower($label) : 'Go on to '.strtolower($label) }}
                                @endif
                            </button>
                        </form>
                    @endforeach
                </div>
            </div>
        </div>
    @endif
</div>
