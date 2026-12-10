{{-- A question the reader asked on the side, mid-quiz, and Ibid's answer. --}}
@if ($turn->role === \App\Models\Turn::STUDENT)
    <div class="bas-msg is-me">
        <div class="bas-bubble is-aside"><div class="bas-who">Your question</div>{{ $turn->body }}</div>
    </div>
@else
    <div class="bas-msg is-bas">
        <div class="bas-bubble bas-feedback is-plain">
            <div class="bas-who">Ibid</div>
            <div class="bas-prose bas-math">{{ \App\Readings\Cite::text(\App\Bas\Tutor::plain($turn->body ?? ''), \App\Readings\Cite::forDiscussion($discussion)) }}</div>
            @include('discussions.citations', ['citations' => $turn->citations ?? [], 'author' => $author])
                @include('discussions.beyond')
                @include('discussions.issues')
            @include('discussions.usage')
        </div>
    </div>
@endif
