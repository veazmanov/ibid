{{-- The two ways in: chat first, or browse the collections. --}}
<nav class="bas-tabs mb-8" aria-label="Ways in">
    <a href="{{ route('home') }}" class="{{ request()->routeIs('home') ? 'is-on' : '' }}" @if (request()->routeIs('home')) aria-current="page" @endif>Start a chat</a>
    <a href="{{ route('library') }}" class="{{ request()->routeIs('library') ? 'is-on' : '' }}" @if (request()->routeIs('library')) aria-current="page" @endif>Browse literature</a>
</nav>
