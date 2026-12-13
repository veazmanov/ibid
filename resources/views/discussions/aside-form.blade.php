{{-- Step out of the quiz: ask Ibid about the text, then carry on with the open question. --}}
@if ($discussion->canAskAside())
    <div class="bas-aside" x-data="{ open: false, busy: false, text: '' }" @bas-ask.window="open = true; $nextTick(() => $refs.aside.focus())">
        @unless ($inRow ?? false)
            <div class="flex justify-end" x-show="!open">
                <button type="button" class="rp-btn" @click="open = true; $nextTick(() => $refs.aside.focus())">Ask a question</button>
            </div>
        @endunless
        <form method="POST" action="{{ route('discussions.answer', $discussion) }}" data-bas-async class="bas-compose" x-show="open" x-cloak @submit="busy = true">
            @csrf
            <input type="hidden" name="aside" value="1">
            <div x-data="basCost(@js(route('discussions.cost', $discussion).'?n='.$discussion->turns->count()))" style="display: contents">
            <textarea name="answer" rows="3" x-ref="aside" x-model="text" required maxlength="{{ \App\Bas\Tutor::MAX_CHARS }}" aria-label="Your question for Ibid"
                placeholder="For example: show me every passage about the College of Fort William. The question above stays open."
                @keydown.meta.enter.prevent="$el.form.requestSubmit()" @keydown.ctrl.enter.prevent="$el.form.requestSubmit()"></textarea>
            <div class="flex items-center justify-between gap-3">
                <button type="button" class="bas-link" @click="open = false; $dispatch('bas-ask-done')">Back to the quiz</button>
                <div class="flex items-center gap-3">
                    <span class="bas-meta" x-text="sizeAndCost('aside', text)"></span>
                    <button type="submit" class="rp-btn rp-btn-solid" x-bind:disabled="busy || text.trim() === ''">Ask</button>
                </div>
            </div>
            </div>
        </form>
    </div>
@endif
