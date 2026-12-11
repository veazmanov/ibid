<x-app-layout :title="$list->name">
    @include('partials.breadcrumb', ['crumbs' => [route('library') => 'Library', route('lists.index') => 'Reading lists', '' => $list->name]])
    <div x-data="{ renaming: false }">
        <h1 class="bas-h1" x-show="! renaming">{{ $list->name }} <button type="button" class="bas-link bas-meta" @click="renaming = true">Rename</button></h1>
        <form x-show="renaming" x-cloak method="POST" action="{{ route('lists.update', $list) }}" class="flex gap-2 mb-4">
            @csrf @method('PATCH')
            <input name="name" required maxlength="100" value="{{ $list->name }}" class="rp-input" aria-label="List name">
            <button type="submit" class="rp-btn">Save</button>
        </form>
    </div>
    <p class="bas-meta mb-6">Your own reading list; only you see it.</p>

    @if ($readings->isEmpty())
        <p class="bas-meta mb-6">No readings yet. Add some below.</p>
    @endif
    <ul class="space-y-3 mb-8">
        @foreach ($readings as $reading)
            @php($style = \App\Readings\Cite::style($reading->course))
            <li class="bas-reading is-clickable">
                <div class="bas-ref">{!! $reading->referenceHtml($style) !!}</div>
                <div class="bas-reading-action">
                    <a class="bas-card-link" href="{{ str_starts_with($reading->course, 'own:') ? route('texts.show', \App\Models\UserText::idFromSlug($reading->slug)) : route('readings.show', $reading->slug) }}" aria-label="Open {{ $reading->author }} ({{ $reading->year }})"></a>
                    <form method="POST" action="{{ route('lists.remove', [$list, $reading->slug]) }}" style="position: relative; z-index: 2;">
                        @csrf @method('DELETE')
                        <button type="submit" class="bas-link bas-meta" title="Take it off this list">Remove</button>
                    </form>
                </div>
            </li>
        @endforeach
    </ul>

    @if ($addable->isNotEmpty())
        <form method="POST" action="{{ route('lists.add', $list) }}" class="flex gap-2 items-start flex-wrap mb-10">
            @csrf
            <select name="reading" class="rp-input" style="max-width: 32rem;" aria-label="A reading to add">
                @foreach ($addable->groupBy('collection') as $collection => $items)
                    <optgroup label="{{ $collection }}">
                        @foreach ($items as $a)<option value="{{ $a['slug'] }}">{{ $a['label'] }}, {{ \Illuminate\Support\Str::limit($a['title'], 70) }}</option>@endforeach
                    </optgroup>
                @endforeach
            </select>
            <button type="submit" class="rp-btn">Add to list</button>
            @error('reading')<p class="rp-error w-full">{{ $message }}</p>@enderror
        </form>
    @endif

    <form method="POST" action="{{ route('lists.destroy', $list) }}" onsubmit="return confirm('Delete this list? The readings themselves stay where they are.')">
        @csrf @method('DELETE')
        <button type="submit" class="bas-link bas-meta">Delete this list</button>
    </form>
</x-app-layout>
