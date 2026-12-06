<x-app-layout title="Courses">

    <div class="bas-greeting-home">@include('partials.greeting')</div>
    <h1 class="bas-h1">Courses</h1>
    <form method="GET" action="{{ route('search') }}" class="bas-search mb-6" role="search">
        <input type="search" name="q" class="rp-input" placeholder="Search all readings" aria-label="Search all readings">
        <button type="submit" class="rp-btn">Search</button>
    </form>

    @include('partials.credit', ['user' => auth()->user()])

    @if (session('status'))
        <div class="rp-flash mb-6">{{ session('status') }}</div>
    @endif


    <ul class="space-y-3">
        @foreach ($courses as $slug => $course)
            @php($readings = $course['weeks']->flatten(1))
            @php($open = auth()->user()->canReadCourse($course, $slug))
            <li class="bas-reading {{ $open ? '' : 'is-unavailable' }}">
                <div class="bas-ref" style="padding-left: 0; text-indent: 0;">
                    <a href="{{ route('courses.show', $slug) }}" class="font-semibold" style="color: var(--ink);">{{ $course['title'] }}</a>
                    <span class="bas-meta">{{ $course['name'] }}</span>
                    <div class="bas-meta">{{ $readings->count() }} readings over {{ $course['weeks']->count() }} weeks, {{ $readings->filter->isAvailable()->count() }} ready to discuss{{ $open ? '' : ' · Unavailable' }}</div>
                </div>
                <div class="bas-reading-action">
                    <a class="rp-btn rp-btn-solid" href="{{ route('courses.show', $slug) }}">Readings</a>
                </div>
            </li>
        @endforeach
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
