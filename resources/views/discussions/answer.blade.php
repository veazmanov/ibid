{{-- Ibid's answer, with each quotation right after the paragraph it supports ([Qn] marks); the rest follow. --}}
@php([$parts, $rest] = $turn->inlineQuotes())
@foreach ($parts as [$paragraph, $quotes])
    @if (filled($paragraph))<div class="bas-prose bas-math bas-free-answer">{{ \App\Readings\Cite::text(\App\Bas\Tutor::plain($paragraph), \App\Readings\Cite::forDiscussion($discussion)) }}</div>@endif
    @include('discussions.citations', ['citations' => $quotes, 'author' => $author])
@endforeach
@include('discussions.citations', ['citations' => $rest, 'author' => $author])
