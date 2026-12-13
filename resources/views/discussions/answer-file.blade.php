{{-- One Ibid answer as a standalone page: the .html download, and the source of the .pdf (Dompdf: simple CSS only). --}}
@php($r = $discussion->reading())
@php($style = \App\Readings\Cite::forDiscussion($discussion))
@php([$parts, $rest] = $turn->inlineQuotes())
@php($cite = fn (array $c) => '('.(isset($c['author']) ? e($c['author']).', ' : '').e($c['page']).(($c['verified'] ?? true) ? '' : ', not found in the text').')')
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Ibid{{ $r ? ' · '.$r->author.' ('.$r->year.')' : '' }}</title>
<style>
    body { font-family: 'DejaVu Serif', Georgia, serif; font-size: 11pt; line-height: 1.5; color: #222; max-width: 40em; margin: 2em auto; padding: 0 1em; }
    .meta { font-size: 9pt; color: #666; }
    h1 { font-size: 13pt; margin: 0 0 .2em; }
    .asked { background: #f2f0eb; padding: .6em .9em; margin: 1.2em 0; white-space: pre-wrap; }
    .who { font-size: 8.5pt; text-transform: uppercase; letter-spacing: .06em; color: #777; margin-bottom: .3em; }
    p { margin: 0 0 .8em; }
    blockquote { margin: .4em 0 1em 1.4em; padding-left: .8em; border-left: 2px solid #ccc; }
    blockquote .ref { color: #666; font-size: 9.5pt; }
    .note { font-size: 9.5pt; color: #444; margin-top: .3em; }
    .beyond { border-top: 1px solid #ddd; margin-top: 1.4em; padding-top: .8em; }
    a { color: #335; overflow-wrap: anywhere; }
</style>
</head>
<body>
@if ($r)
    <h1>{{ $r->author }} ({{ $r->year }}), <em>{{ $r->title }}</em></h1>
    <div class="meta">{!! $r->referenceHtml($style) !!}</div>
@endif
@foreach ($discussion->attached() as $a)
    <div class="meta">Also reading: {!! $a->referenceHtml($style) !!}</div>
@endforeach

@if ($question)
    <div class="asked"><div class="who">You asked</div>{{ trim($question->body) }}</div>@if ($about = $question->excerptLabel($discussion))<div class="meta">Asked about {{ $about }}</div>@endif
@endif

<div class="who">Ibid · {{ \App\Bas\Tutor::modelLabel($turn->usage['ibid']['model'] ?? $discussion->modelId()) }} · {{ $turn->created_at->format('j F Y, H:i') }}</div>
@foreach (array_merge($parts, [['', $rest]]) as [$paragraph, $quotes])
    @foreach (preg_split('/\n\s*\n/', trim(\App\Readings\Cite::text(\App\Bas\Tutor::plain($paragraph), $style))) as $p)
        @if (filled($p))<p>{!! nl2br(e($p)) !!}</p>@endif
    @endforeach
    @foreach ($quotes as $c)
        <blockquote>“{{ trim(preg_replace('/\s+/', ' ', $c['quote'])) }}” <span class="ref">{!! $cite($c) !!}</span>
            @foreach ($c['notes'] ?? [] as $n)<div class="note">Note {{ $n['n'] }}: {{ $n['text'] }}</div>@endforeach
        </blockquote>
    @endforeach
@endforeach

@if (filled($turn->beyond))
    <div class="beyond">
        <div class="who">{{ filled($turn->body) ? 'Beyond the text (general knowledge, not from the reading)' : 'General knowledge (no reading attached yet; unchecked)' }}</div>
        @foreach (preg_split('/\n\s*\n/', trim($turn->beyond)) as $p)<p>{!! nl2br(e($p)) !!}</p>@endforeach
        @foreach ($turn->sources ?? [] as $source)<div class="meta">Wikipedia: <a href="{{ $source['url'] }}">{{ $source['title'] }}</a></div>@endforeach
    </div>
@endif

<p class="meta" style="margin-top: 2em;">From Ibid, your scrupulous research assistant: <a href="{{ route('discussions.show', $discussion) }}">{{ route('discussions.show', $discussion) }}</a></p>
</body>
</html>
