{{-- Copy one answer, or download it on its own. --}}
@if (filled($turn->body) || filled($turn->beyond) || ! empty($turn->citations))
    @php($copy = trim(preg_replace("/\n{3,}/", "\n\n", view('discussions.answer-text', ['t' => $turn, 'width' => 100000])->render())))
    <div class="bas-answer-actions" x-data="{ copied: false, text: @js($copy) }">
        <button type="button" class="bas-link" @click="navigator.clipboard.writeText(text).then(() => { copied = true; setTimeout(() => copied = false, 1600) })" x-text="copied ? 'Copied' : 'Copy'" title="Copy this answer, with its quotations and pages, as plain text"></button>
        <span class="bas-meta">· Download</span>
        @foreach (['txt', 'html', 'pdf'] as $f)
            <a class="bas-link" href="{{ route('discussions.answer-file', [$discussion, $turn, $f]) }}" download>.{{ $f }}</a>
        @endforeach
    </div>
@endif
