<x-app-layout title="Reading lists">
    @include('partials.breadcrumb', ['crumbs' => [route('library') => 'Library', '' => 'Reading lists']])
    <h1 class="bas-h1">Reading lists</h1>
    <p class="bas-lede">Your own lists of readings, gathered from any collection you can use: a syllabus, an essay's sources, a theme. Only you see them.</p>
    @if (session('status'))<div class="rp-flash mb-6">{{ session('status') }}</div>@endif

    @if ($lists->isNotEmpty())
        <ul class="space-y-3 mb-8">
            @foreach ($lists as $list)
                @php($n = count($list->slugs()))
                <li class="bas-reading is-clickable">
                    <div class="bas-ref" style="padding-left: 0; text-indent: 0;">
                        <a href="{{ route('lists.show', $list) }}" class="font-semibold" style="color: var(--ink);">{{ $list->name }}</a>
                        <div class="bas-meta">{{ $n === 1 ? '1 reading' : "{$n} readings" }}</div>
                    </div>
                    <div class="bas-reading-action"><a class="bas-card-link" href="{{ route('lists.show', $list) }}" aria-label="Open {{ $list->name }}"></a></div>
                </li>
            @endforeach
        </ul>
    @endif

    <form method="POST" action="{{ route('lists.store') }}" class="flex gap-2 items-start flex-wrap">
        @csrf
        <input name="name" required maxlength="100" class="rp-input" placeholder="Name of a new list" aria-label="Name of a new list" value="{{ old('name') }}">
        <button type="submit" class="rp-btn">New list</button>
        @error('name')<p class="rp-error w-full">{{ $message }}</p>@enderror
    </form>
</x-app-layout>
