{{-- Free discussion: the student asks, Ibid answers from the text. --}}
<div class="bas-msg is-bas">
    <div class="bas-bubble">
        <div class="bas-prose">@if ($discussion->reading_slug)Ask me anything about this text. I'll answer from the text, with the passages and pages, and tell you when it doesn't settle the question; anything I add from general knowledge is set apart.@else Ask me anything. No reading is attached yet, so I'll answer from general knowledge, which you should check. Attach a reading with the paperclip and I'll answer from the text, with pages.@endif</div>
    </div>
</div>

@foreach ($turns as $turn)
    @if ($turn->role === \App\Models\Turn::STUDENT)
        <div class="bas-msg is-me">
            <div class="bas-bubble bas-free-answer">@if ($turn->find)<span class="bas-find-label">@include('partials.find-icon') Find</span> @endif{{ $turn->body }}</div>
            @if ($about = $turn->excerptLabel($discussion))<div class="bas-meta bas-asked-about">about {{ $about }}</div>@endif
        </div>
    @else
        <div class="bas-msg is-bas">
            <div class="bas-bubble bas-feedback is-plain">
                @if ($turn->find)
                    <div class="bas-who">{{ count($turn->citations ?? []) === 1 ? '1 passage' : count($turn->citations ?? []).' passages' }} · found by {{ \App\Bas\Tutor::modelLabel(config('bas.anthropic.find_model')) }}</div>
                @endif
                @include('discussions.answer')
                @include('discussions.beyond')
                @include('discussions.issues')
                @include('discussions.usage')
                @include('discussions.answer-actions')
            </div>
        </div>
    @endif
@endforeach

@php($attached = $discussion->attached())
@if ($discussion->canAsk())
    <form method="POST" action="{{ route('discussions.answer', $discussion) }}" data-bas-async
        class="bas-compose" x-data="basDraft(@js($discussion->draft ?? ''), @js(route('discussions.draft', $discussion)))" @submit="sending()">
        @csrf
        <div x-data="basCost(@js(route('discussions.cost', $discussion).'?n='.$turns->count()))" style="display: contents">
        @if ($chatReading = $discussion->reading())
            <div class="bas-part-row" x-data="basPart({ label: @js($discussion->excerptLabel(false) ?? ''), initial: @js(\App\Readings\Excerpt::ranges($chatReading, $discussion->excerpt)), postUrl: @js(route('discussions.excerpt', $discussion)) })">
                @include('partials.part-picker', ['partsUrl' => \Illuminate\Support\Js::from(route('readings.parts', $discussion->reading_slug)), 'compact' => true])
            </div>
        @endif
        @if ($discussion->file)
            <div class="mb-1" x-data="basAttach([], null, 5, [], @js(route('discussions.file', $discussion)))"><span class="bas-chip" title="Instructions or context for this chat only">@include('partials.clip-icon') {{ $discussion->file->name }} <span class="bas-meta">your file · {{ $discussion->file->words() }}</span><button type="button" @click="removeFile()" aria-label="Remove your file">×</button></span><span class="rp-error" x-show="error" x-text="error"></span></div>
        @endif
        <textarea name="answer" rows="3" x-model="text" required maxlength="{{ \App\Bas\Tutor::MAX_CHARS }}" aria-label="Your question"
            placeholder="{{ $turns->isEmpty() ? 'Ask Ibid about the text…' : 'Ask a follow-up, or something new…' }}"
            @keydown.meta.enter.prevent="$el.form.requestSubmit()" @keydown.ctrl.enter.prevent="$el.form.requestSubmit()"></textarea>
        <div class="flex items-center justify-between gap-3">
            <span class="bas-meta"><span x-text="status()"></span> ⌘/Ctrl + Enter to send<span x-show="cost('ask')" x-text="' · ' + [size('ask'), 'Ask ' + cost('ask', text) + (cost('find') ? ', Find ' + cost('find', text) : '')].filter(Boolean).join(' · ')"></span></span>
            <div class="flex items-center gap-2">
                @if ($discussion->canAsk())
                    @php($attachable = $discussion->canAttachMore() ? app(\App\Readings\ReadingLibrary::class)->attachable(auth()->user(), [$discussion->reading_slug, ...($discussion->attached_slugs ?? [])]) : [])
                    <span x-data="basAttach(@js($attachable), @js(route('discussions.attach', $discussion)), 5, [], @js(route('discussions.file', $discussion)))">
                        <button type="button" class="rp-btn bas-clip" @click="show()" x-bind:disabled="busy" title="{{ $discussion->reading_slug ? 'Attach another reading to compare with this one ('.count($attached).' of '.\App\Models\Discussion::MAX_ATTACHED.' attached), or add a .txt file with instructions or context' : 'Attach a reading: Ibid then answers from the text, with pages. Or add a .txt file with instructions or context.' }}">@include('partials.clip-icon')<span class="sr-only">Attach a reading or file</span></button>
                        @include('partials.attach-picker', ['addUrl' => route('texts.index', ['chat' => $discussion->id]).'#add', 'fileLabel' => $discussion->file ? 'Replace your file' : 'Add a file'] + ($discussion->reading_slug ? [] : ['pickerIntro' => "It becomes this chat's reading: from then on Ibid answers from the text, with pages, and you can find passages or take a quiz on it. Up to five more can be attached after it."]))
                    </span>
                @endif
                @if ($discussion->reading_slug)<button type="submit" name="find" value="1" class="rp-btn" x-bind:disabled="busy || text.trim() === ''"
                    title="Calls a small model ({{ \App\Bas\Tutor::modelLabel(config('bas.anthropic.find_model')) }}) which only finds the requisite bits in the text, with no commentary.">@include('partials.find-icon') Find</button>@endif
                <button type="submit" class="rp-btn rp-btn-solid" x-bind:disabled="busy || text.trim() === ''">Ask</button>
            </div>
        </div>
        </div>
    </form>
@endif
