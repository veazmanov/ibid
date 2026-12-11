{{-- A question the reader asked on the side, mid-quiz, and Ibid's answer. --}}
@if ($turn->role === \App\Models\Turn::STUDENT)
    <div class="bas-msg is-me">
        <div class="bas-bubble is-aside"><div class="bas-who">Your question</div>{{ $turn->body }}</div>
    </div>
@else
    <div class="bas-msg is-bas">
        <div class="bas-bubble bas-feedback is-plain">
            <div class="bas-who">Ibid</div>
            @include('discussions.answer')
                @include('discussions.beyond')
                @include('discussions.issues')
            @include('discussions.usage')
                @include('discussions.answer-actions')
        </div>
    </div>
@endif
