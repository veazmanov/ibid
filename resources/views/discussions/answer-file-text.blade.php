{{-- One Ibid answer as a .txt file (raw output). --}}
@php($r = $discussion->reading())
{!! $r ? $r->author.' ('.$r->year.'), '.$r->title : 'Chat with Ibid' !!}
{!! $r ? $r->bibliography() : '' !!}
@foreach ($discussion->attached() as $a)
Also reading: {!! $a->bibliography() !!}
@endforeach

@if ($question)
YOU ASKED:
{!! wordwrap(trim($question->body), 76, "\n", false) !!}
@if ($about = $question->excerptLabel($discussion))
(about {!! $about !!})
@endif

@endif
IBID ({!! \App\Bas\Tutor::modelLabel($turn->usage['ibid']['model'] ?? $discussion->modelId()) !!}, {!! $turn->created_at->format('j F Y, H:i') !!}):
@include('discussions.answer-text', ['t' => $turn])

From Ibid, your scrupulous research assistant: {!! route('discussions.show', $discussion) !!}
