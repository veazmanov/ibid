{{-- One demo conversation (resources/demos/*.json). Each message comes in as it scrolls into view. --}}
<div class="bas-chat bas-sample" x-data="basReveal" aria-label="A sample exchange with Ibid on {{ $demo['author'] }}">
    @foreach ($demo['messages'] as $m)
        @if ($m['from'] === 'student')
            <div class="bas-msg is-me bas-reveal">
                <div class="bas-bubble bas-free-answer">{{ $m['text'] }}</div>
            </div>
        @elseif (empty($m['citations']) && empty($m['verdict']))
            <div class="bas-msg is-bas bas-reveal">
                <div class="bas-bubble">
                    @isset($m['label'])<div class="bas-who">{{ $m['label'] }}</div>@endisset
                    <div class="bas-prose">{{ $m['text'] }}</div>
                </div>
            </div>
        @else
            <div class="bas-msg is-bas bas-reveal">
                <div class="bas-bubble bas-feedback {{ ['right' => 'is-correct', 'partly' => 'is-partly', 'wrong' => 'is-wrong'][$m['verdict'] ?? ''] ?? 'is-plain' }}">
                    @isset($m['label'])<div class="bas-who">{{ $m['label'] }}</div>@endisset
                    <div class="bas-prose bas-free-answer">{{ $m['text'] }}</div>
                    @include('discussions.citations', [
                        'author' => $demo['author'],
                        'citations' => collect($m['citations'] ?? [])->map(fn ($c) => $c + ['verified' => true])->all(),
                    ])
                </div>
            </div>
        @endif
    @endforeach
</div>
