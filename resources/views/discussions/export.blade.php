{{-- One chat as plain text (served as text/plain, so output is raw). --}}
@php($r = $discussion->reading())
@php($wrap = fn (string $s, string $indent = '') => $indent.str_replace("\n", "\n".$indent, wordwrap(trim($s), 76 - strlen($indent), "\n", false)))
@php($quote = fn (array $cs) => collect($cs)->map(fn ($c) => $wrap('“'.trim(preg_replace('/\s+/', ' ', $c['quote'])).'” ('.(isset($c['author']) ? $c['author'].', ' : '').$c['page'].(($c['verified'] ?? true) ? '' : ', not found in the text').')'.collect($c['notes'] ?? [])->map(fn ($n) => "\n\nNote {$n['n']}: {$n['text']}")->implode(''), '    '))->implode("\n\n"))
{!! $r ? $r->author.' ('.$r->year.'), '.$r->title : $discussion->reading_slug !!}
{!! $discussion->settingsLabel() !!}
{!! $r ? strip_tags(str_replace('*', '', $r->apa)) : '' !!}
@foreach ($discussion->attached() as $a)
Also reading: {!! strip_tags(str_replace('*', '', $a->apa)) !!}
@endforeach

Chat with Ibid, your scrupulous research assistant ({!! \App\Bas\Tutor::modelLabel($discussion->modelId()) !!}), started {!! $discussion->created_at->format('j F Y, H:i') !!}, {!! $discussion->statusLabel() !!}.
Exported {!! now()->format('j F Y, H:i') !!} from {!! url('/') !!}

@php($n = 0)
@foreach ($discussion->timeline() as [$kind, $t])
@if ($t->role === \App\Models\Turn::STUDENT)
@php($mark = $t->verdict ? (['right' => 'right', 'partly' => 'partly right', 'wrong' => 'not quite', 'unsure' => "didn't know yet"][$t->verdict] ?? $t->verdict) : (! $discussion->isFree() && $t->correct !== null ? ($t->correct ? 'right' : 'not right') : null))
{!! $t->aside ? 'YOU ASKED' : 'YOU' !!}{!! $mark ? ' ('.$mark.')' : '' !!}:
{!! $wrap($t->body) !!}

@elseif ($kind !== 'question')
IBID:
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
@else
@php($n++)
QUESTION {!! $n !!}:
{!! $wrap($t->question) !!}

@foreach ($t->options ?? [] as $i => $o)
{!! $wrap(chr(65 + $i).'. '.$o['text'].($o['correct'] ? '  [right answer]' : ''), '  ') !!}
{!! $wrap($o['feedback'], '     ') !!}

@endforeach
@endif
@endforeach
