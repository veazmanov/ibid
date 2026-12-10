<x-app-layout :title="$reading?->title">
    <div class="mb-8">
        @php($courseSlug = $reading ? app(\App\Readings\ReadingLibrary::class)->courseFor(auth()->user(), $reading) : null)
        @php($course = $courseSlug ? app(\App\Readings\ReadingLibrary::class)->courses()->get($courseSlug) : null)
        @include('partials.breadcrumb', ['crumbs' => array_filter([
            route('home') => 'Courses',
            ($course ? route('courses.show', $courseSlug) : '-') => $course['title'] ?? null,
            ($reading && ! $reading->hidden && $reading->isAvailable() ? route('readings.show', $reading->slug) : '--') => $reading ? $reading->author.' ('.$reading->year.')' : null,
            '' => $discussion->partLabel(),
        ])])
        @php($discussion->loadMissing('turns'))
        <h1 class="bas-thread-title mt-2">@include('partials.rename-thread', ['d' => $discussion])</h1>
        @php($style = \App\Readings\Cite::forDiscussion($discussion))
        <div class="bas-ref mt-2">{!! $reading?->referenceHtml($style) !!}</div>
        @foreach ($discussion->attached() as $attachedReading)
            {{-- The other readings Ibid reads alongside this one. --}}
            <div class="bas-ref mt-1"><span class="bas-chip-inline" title="Attached: Ibid reads this alongside the main reading">@include('partials.clip-icon')</span> {!! $attachedReading->referenceHtml($style) !!}</div>
        @endforeach
        <div class="bas-meta mt-1">
            <span class="bas-part">{{ $discussion->settingsLabel() }}</span>
            Started {{ $discussion->created_at->format('j M Y, H:i') }}
            · <span title="The model Ibid runs on">{{ \App\Bas\Tutor::modelLabel($discussion->modelId()) }}</span>
        </div>
    </div>

    <div data-bas-discussion
        data-next-url="{{ route('discussions.next', $discussion) }}"
        data-chat-url="{{ route('discussions.chat', $discussion) }}"
        data-settings-url="{{ route('settings') }}">
        @include('discussions.chat')

        {{-- Without JavaScript, ask for the next question with a plain form. --}}
        @if ($discussion->awaitingQuestion())
            <noscript>
                <form method="POST" action="{{ route('discussions.next', $discussion) }}" class="mt-4">
                    @csrf
                    <button type="submit" class="rp-btn rp-btn-solid">Next question</button>
                </form>
            </noscript>
        @endif
    </div>

    <div class="mt-10 flex gap-6">
        @unless ($discussion->isFinished())
            <form method="POST" action="{{ route('discussions.finish', $discussion) }}"
                onsubmit="return confirm('{{ $discussion->isOpenEnded() ? 'End this discussion?' : 'End this part now?' }}')">
                @csrf
                <button type="submit" class="bas-link">{{ $discussion->isOpenEnded() ? 'End the discussion' : 'End this part' }}</button>
            </form>
        @endunless
        @if ($reading && auth()->user()->isAdmin() && $reading->isAvailable())
            <a href="{{ route('readings.text', $reading->slug) }}" class="bas-link" title="Only you can see this">Transcription</a>
        @endif
        <a href="{{ route('discussions.export', $discussion) }}" class="bas-link"><svg width="12" height="12" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="display:inline-block;vertical-align:-1px;margin-right:4px"><path d="M8 2v8M4.5 6.5 8 10l3.5-3.5M3 13h10"/></svg>Export as text</a>
        <form method="POST" action="{{ route('discussions.destroy', $discussion) }}"
            onsubmit="return confirm('Delete this chat? This can\'t be undone.')">
            @csrf
            @method('DELETE')
            <button type="submit" class="bas-link">Delete this chat</button>
        </form>
    </div>
</x-app-layout>
