<x-app-layout title="Browse literature">
    @include('partials.home-tabs')
    <div class="flex items-start justify-between gap-4 flex-wrap">
        <h1 class="bas-h1">Browse literature</h1>
    </div>

    @include('partials.credit', ['user' => auth()->user()])

    @if (session('status'))
        <div class="rp-flash mb-6">{{ session('status') }}</div>
    @endif


    @php($allTags = collect(auth()->user()->tagsByReading())->flatten()->unique()->sort()->values())
    @if ($allTags->isNotEmpty())
        <div class="bas-tag-filter mb-6"><span class="bas-meta">Your tags:</span>
            @foreach ($allTags as $t)<a class="bas-tag" href="{{ route('tags.show', $t) }}">{{ $t }}</a>@endforeach
        </div>
    @endif
    <ul class="space-y-3">
        @foreach ($courses as $slug => $course)
            @php($readings = $course['weeks']->flatten(1))
            @php($open = auth()->user()->canReadCourse($course, $slug))
            <li class="bas-reading is-clickable {{ $open ? '' : 'is-unavailable' }}">
                <div class="bas-ref" style="padding-left: 0; text-indent: 0;">
                    <a href="{{ route('courses.show', $slug) }}" class="font-semibold" style="color: var(--ink);">{{ $course['title'] }}</a>
                    <span class="bas-meta">{{ $course['name'] }}</span>
                    <div class="bas-meta">{{ $readings->count() }} readings over {{ $course['weeks']->count() }} weeks, {{ $readings->filter->isAvailable()->count() }} ready to discuss{{ $open ? '' : ' · Unavailable' }}</div>
                </div>
                <div class="bas-reading-action">
                    <a class="bas-card-link" href="{{ route('courses.show', $slug) }}" aria-label="Open {{ $course['title'] }}"></a>
                    <span class="bas-meta">›</span>
                </div>
            </li>
        @endforeach
        {{-- Everyone's one private collection: their own uploads, and any private readings they've been given. --}}
        <li class="bas-reading is-clickable">
            <div class="bas-ref" style="padding-left: 0; text-indent: 0;">
                <a href="{{ route('texts.index') }}" class="font-semibold" style="color: var(--ink);">Private</a>
                <span class="bas-meta">Your own texts and papers, seen only by you</span>
                <div class="bas-meta">{{ $private === 1 ? '1 reading' : "{$private} readings" }}</div>
            </div>
            <div class="bas-reading-action">
                <a class="bas-card-link" href="{{ route('texts.index') }}" aria-label="Open Private"></a>
                <span class="bas-meta">›</span>
            </div>
        </li>
    </ul>

    @if ($logins)
        <section class="mt-10">
            <h2 class="bas-h2">Recent logins</h2>
            <p class="bas-meta mb-3">Only admins see this. Times are Amsterdam time.</p>
            @forelse ($logins as $login)
                <div class="bas-meta">{{ $login->created_at->timezone('Europe/Amsterdam')->format('D j M, H:i') }} · {{ $login->user?->email ?? 'deleted account' }}@if ($login->user)
                    · @php($left = $login->user->freeCreditLeft())
                    {{ $left === null ? 'no limit' : '$'.number_format($left, 2).' of $'.number_format(config('bas.anthropic.free_credit_usd'), 2).' left' }}{{ $login->user->hasApiKey() ? ', own key' : '' }}
                @endif</div>
            @empty
                <p class="bas-meta">No logins recorded yet.</p>
            @endforelse
        </section>
    @endif
</x-app-layout>
