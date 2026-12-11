{{-- One Ibid answer as a .txt file (raw output). --}}
@php($r = $discussion->reading())
{!! $r ? $r->author.' ('.$r->year.'), '.$r->title : 'Chat with Ibid' !!}
{!! $r ? strip_tags(str_replace('*', '', $r->apa)) : '' !!}
@foreach ($discussion->attached() as $a)
Also reading: {!! strip_tags(str_replace('*', '', $a->apa)) !!}
@endforeach

@if ($question)
YOU ASKED:
{!! wordwrap(trim($question->body), 76, "\n", false) !!}

@endif
IBID ({!! \App\Bas\Tutor::modelLabel($turn->usage['ibid']['model'] ?? $discussion->modelId()) !!}, {!! $turn->created_at->format('j F Y, H:i') !!}):
@include('discussions.answer-text', ['t' => $turn])

From Ibid, your scrupulous research assistant: {!! route('discussions.show', $discussion) !!}
