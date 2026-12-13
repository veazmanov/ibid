{{-- Markdown export of all chats (served as text/markdown, so output is raw). --}}
@php($quote = fn (array $cs) => collect($cs)->map(fn ($c) => '> '.str_replace("\n", "\n> ", trim($c['quote']))."\n>\n> — ".$c['page'].(($c['verified'] ?? true) ? '' : ' (not found in text)'))->implode("\n\n"))
# Ibid: chats of {!! $user->email !!}

Exported {!! now()->format('j F Y, H:i') !!}. {!! $chats->count() !!} {!! Str::plural('chat', $chats->count()) !!}.

@foreach ($chats as $d)
@php($r = $d->reading())
---

## {!! $r?->author !!} ({!! $r?->year !!}), {!! $r?->title !!} · {!! $d->settingsLabel() !!}

{!! $r?->bibliography() !!}

Started {!! $d->created_at->format('j F Y, H:i') !!}{!! $d->isFinished() ? ', '.$d->statusLabel() : ', in progress' !!}.

@if ($d->file)
Your file {!! $d->file->name !!}:

> {!! str_replace("\n", "\n> ", trim($d->file->text)) !!}

@endif
@foreach ($d->turns as $t)
@if ($t->role === \App\Models\Turn::STUDENT)
@php($mark = $t->verdict ? (['right' => 'right', 'partly' => 'partly right', 'wrong' => 'not quite', 'unsure' => 'didn\'t know yet'][$t->verdict] ?? $t->verdict) : (! $d->isFree() && $t->correct !== null ? ($t->correct ? 'right' : 'not right') : null))
**You:** {!! $t->body !!}{!! $mark ? ' _('.$mark.')_' : '' !!}


@else
@if (filled($t->body))
**Ibid:** {!! $t->body !!}
@if (filled($t->beyond))

**Beyond the text** (general knowledge, not from the reading): {!! $t->beyond !!}
@endif

@if ($t->citations)
{!! $quote($t->citations) !!}

@endif
@endif
@if (filled($t->question))
**Ibid asks:** {!! $t->question !!}

@foreach ($t->options ?? [] as $i => $o)
{!! chr(65 + $i) !!}. {!! $o['text'] !!}{!! $o['correct'] ? ' **(right answer)**' : '' !!}  
   {!! $o['feedback'] !!}

@endforeach
@endif
@endif
@endforeach
@endforeach
