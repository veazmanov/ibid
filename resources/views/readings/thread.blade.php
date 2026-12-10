{{-- One thread in a reading's list. $main: name the thread's main reading (for "Mentioned in"). --}}
@php($attached = $d->attached())
<div class="bas-thread">
    <div>
        @if ($main ?? false)<a href="{{ route('discussions.show', $d) }}">{{ $d->title() }}</a>@else @include('partials.rename-thread', ['d' => $d, 'link' => true]) @endif
        <div class="bas-meta">
            @if ($main ?? false)@php($r = $d->reading()){{ $r ? $r->author.' ('.$r->year.')' : 'No reading' }} · @endif
            {{ $d->created_at->timezone('Europe/Amsterdam')->format('j M Y') }} · {{ $d->statusLabel() }}
            @unless ($main ?? false)@foreach ($attached as $a) · <span class="bas-chip">@include('partials.clip-icon') {{ $a->author }} ({{ $a->year }})</span>@endforeach @endunless
        </div>
    </div>
</div>
