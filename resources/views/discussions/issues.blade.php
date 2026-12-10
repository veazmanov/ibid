{{-- Transcription errors Ibid noticed: the reader fixes their own text, or reports one from the library. --}}
@if (! empty($turn->issues))
    <div class="bas-issues">
        <div class="bas-beyond-label">Possible transcription {{ count($turn->issues) === 1 ? 'error' : 'errors' }} spotted</div>
        <ul>
            @foreach ($turn->issues as $i => $issue)
                @php($own = \App\Models\UserText::idFromSlug($issue['reading']))
                <li>
                    <span class="bas-meta">{{ $issue['page'] }}</span> “{{ $issue['text'] }}”@if (filled($issue['correction'])) → “{{ $issue['correction'] }}”@endif
                    @if ($own)
                        <a href="{{ route('texts.edit', $own) }}" class="bas-link">Fix it in your text</a>
                    @elseif (! empty($issue['reported']))
                        <span class="bas-meta">· Reported, thank you</span>
                    @else
                        <form method="POST" action="{{ route('discussions.report', [$discussion, $turn, $i]) }}" class="inline" data-bas-report>
                            @csrf
                            <button type="submit" class="bas-link" title="Tell the collection's owner, so the text can be corrected">Report this</button>
                        </form>
                    @endif
                </li>
            @endforeach
        </ul>
    </div>
@endif
