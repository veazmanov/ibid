{{-- One Ibid answer as plain text: paragraphs, each quotation after its paragraph, then what's beyond the text. Used by the chat export and the answer's own Copy and .txt. --}}
@php($wrap = fn (string $s, string $indent = '') => $indent.str_replace("\n", "\n".$indent, wordwrap(trim($s), ($width ?? 76) - strlen($indent), "\n", false)))
@php($quote = fn (array $cs) => collect($cs)->map(fn ($c) => $wrap('“'.trim(preg_replace('/\s+/', ' ', $c['quote'])).'” ('.(isset($c['author']) ? $c['author'].', ' : '').$c['page'].(($c['verified'] ?? true) ? '' : ', not found in the text').')'.collect($c['notes'] ?? [])->map(fn ($n) => "\n\nNote {$n['n']}: {$n['text']}")->implode(''), '    '))->implode("\n\n"))
@php([$parts, $rest] = $t->inlineQuotes())
@foreach ($parts as [$paragraph, $quotes])
@if (filled($paragraph))
{!! $wrap($paragraph) !!}

@endif
@if ($quotes)
{!! $quote($quotes) !!}

@endif
@endforeach
@if ($rest)
{!! $quote($rest) !!}

@endif
@if (filled($t->beyond))
{!! filled($t->body) ? 'BEYOND THE TEXT (general knowledge, not from the reading):' : 'GENERAL KNOWLEDGE (no reading attached yet; unchecked):' !!}
{!! $wrap($t->beyond) !!}
@foreach ($t->sources ?? [] as $source)
    Wikipedia: {!! $source['title'] !!}, {!! $source['url'] !!}
@endforeach
@endif
