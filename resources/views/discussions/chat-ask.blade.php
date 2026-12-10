{{-- Free discussion: the student asks, Ibid answers from the text. --}}
<div class="bas-msg is-bas">
    <div class="bas-bubble">
        <div class="bas-prose">Ask me anything about this text. I'll answer from the text alone, with the passages and pages, and tell you when it doesn't settle the question.</div>
    </div>
</div>

@foreach ($turns as $turn)
    @if ($turn->role === \App\Models\Turn::STUDENT)
        <div class="bas-msg is-me">
            <div class="bas-bubble bas-free-answer">@if ($turn->find)<span class="bas-find-label">@include('partials.find-icon') Find</span> @endif{{ $turn->body }}</div>
        </div>
    @else
        <div class="bas-msg is-bas">
            <div class="bas-bubble bas-feedback is-plain">
                @if ($turn->find)
                    <div class="bas-who">{{ count($turn->citations ?? []) === 1 ? '1 passage' : count($turn->citations ?? []).' passages' }} · found by {{ \App\Bas\Tutor::modelLabel(config('bas.anthropic.find_model')) }}</div>
                @endif
                @if (filled($turn->body))<div class="bas-prose bas-math bas-free-answer">{{ \App\Readings\Cite::text(\App\Bas\Tutor::plain($turn->body), \App\Readings\Cite::forDiscussion($discussion)) }}</div>@endif
                @include('discussions.citations', ['citations' => $turn->citations ?? [], 'author' => $author])
                @include('discussions.beyond')
                @include('discussions.usage')
            </div>
        </div>
    @endif
@endforeach

@php($attached = $discussion->attached())
@if ($discussion->canAsk())
    <form method="POST" action="{{ route('discussions.answer', $discussion) }}" data-bas-async
        class="bas-compose" x-data="basDraft(@js($discussion->draft ?? ''), @js(route('discussions.draft', $discussion)))" @submit="sending()">
        @csrf
        <div x-data="basTokens(@js(route('discussions.tokens', $discussion).'?n='.$turns->count()))" style="display: contents">
        <textarea name="answer" rows="3" x-model="text" required maxlength="{{ \App\Bas\Tutor::MAX_CHARS }}" aria-label="Your question"
            placeholder="{{ $turns->isEmpty() ? 'Ask Ibid about the text…' : 'Ask a follow-up, or something new…' }}"
            @keydown.meta.enter.prevent="$el.form.requestSubmit()" @keydown.ctrl.enter.prevent="$el.form.requestSubmit()"></textarea>
        <div class="flex items-center justify-between gap-3">
            <span class="bas-meta"><span x-text="status()"></span> ⌘/Ctrl + Enter to send<span x-show="n('ask')" x-text="' · Ask ' + n('ask', text) + ', Find ' + n('find', text) + ' input tokens'"></span></span>
            <div class="flex items-center gap-2">
                @if ($discussion->canAttachMore() && ($attachable = app(\App\Readings\ReadingLibrary::class)->attachable(auth()->user(), [$discussion->reading_slug, ...($discussion->attached_slugs ?? [])])))
                    <span x-data="basAttach(@js($attachable), @js(route('discussions.attach', $discussion)))">
                        <button type="button" class="rp-btn bas-clip" @click="show()" x-bind:disabled="busy" title="Attach another reading to compare with this one ({{ count($attached) }} of {{ \App\Models\Discussion::MAX_ATTACHED }} attached). It stays for the rest of the chat.">@include('partials.clip-icon')<span class="sr-only">Attach a reading</span></button>
                        @include('partials.attach-picker')
                    </span>
                @endif
                <button type="submit" name="find" value="1" class="rp-btn" x-bind:disabled="busy || text.trim() === ''"
                    title="Calls a small model ({{ \App\Bas\Tutor::modelLabel(config('bas.anthropic.find_model')) }}) which only finds the requisite bits in the text, with no commentary.">@include('partials.find-icon') Find</button>
                <button type="submit" class="rp-btn rp-btn-solid" x-bind:disabled="busy || text.trim() === ''">Ask</button>
            </div>
        </div>
        </div>
    </form>
@endif
