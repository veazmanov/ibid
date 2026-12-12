{{-- Beside every page (a drawer on narrow screens), and the same on all of them: new chat, recent chats, the collections. A reading's own chats are listed on its page. --}}
@php($current = request()->route('discussion'))
@php($library = app(\App\Readings\ReadingLibrary::class))
<aside class="bas-sidebar" :class="{ 'is-open': sidebar }" aria-label="Chats">
    <div class="bas-sidebar-head">
        <span class="bas-who">Chats</span>
        <button type="button" class="bas-sidebar-close" @click="sidebar = false" aria-label="Close">×</button>
    </div>
    @php($chats = auth()->user()->discussions()->with('turns')->latest('id')->limit(30)->get())
    <div class="bas-sidebar-new">
        <a href="{{ route('home') }}" class="rp-btn rp-btn-solid bas-new-chat"><span aria-hidden="true">+</span> New chat</a>
    </div>
    @if ($chats->isNotEmpty())
        <ul>
            @foreach ($chats as $d)
                @php($r = $d->reading())
                <li>
                    <a href="{{ route('discussions.show', $d) }}" class="{{ $current?->is($d) ? 'is-current' : '' }}">
                        <span class="bas-sidebar-title">{{ $d->title() }}</span>
                        <span class="bas-sidebar-sub">{{ $d->created_at->timezone('Europe/Amsterdam')->format('j M') }} · {{ $r ? $r->author.' ('.$r->year.')' : 'no reading' }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
    <div class="bas-who px-3 mt-4">Library</div>
    <ul>
        @foreach ($library->courses()->filter(fn ($c, $s) => ! $c['private'] && auth()->user()->canSeeCourse($c, $s)) as $s => $c)
            <li><a href="{{ route('courses.show', $s) }}"><span class="bas-sidebar-title">{{ $c['title'] }}</span><span class="bas-sidebar-sub">{{ $c['name'] }}</span></a></li>
        @endforeach
        <li><a href="{{ route('texts.index') }}"><span class="bas-sidebar-title">Private</span><span class="bas-sidebar-sub">Your own texts and papers</span></a></li>
        <li><a href="{{ route('lists.index') }}"><span class="bas-sidebar-title">Reading lists</span><span class="bas-sidebar-sub">Your own lists, from any collection</span></a></li>
    </ul>
    <div class="bas-sidebar-menu bas-narrow-only">
        <a href="{{ route('settings') }}">Settings</a>
        <a href="{{ route('about') }}">About</a>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit">Log out</button>
        </form>
    </div>
</aside>
<div class="bas-sidebar-backdrop" x-show="sidebar" x-cloak @click="sidebar = false"></div>
