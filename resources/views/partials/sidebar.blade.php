{{-- Beside every page (a drawer on narrow screens): on a reading or a chat on one, that reading's threads; elsewhere, recent chats and the collections. --}}
@php($current = request()->route('discussion'))
@php($slug = $current?->reading_slug ?? (request()->routeIs('readings.*') ? request()->route('slug') : null))
@php($library = app(\App\Readings\ReadingLibrary::class))
@php($sideReading = $slug ? $library->find($slug) : null)
<aside class="bas-sidebar" :class="{ 'is-open': sidebar }" aria-label="{{ $sideReading ? 'Threads' : 'Chats' }}">
    <div class="bas-sidebar-head">
        <span class="bas-who">{{ $sideReading ? 'Threads' : 'Chats' }}</span>
        <button type="button" class="bas-sidebar-close" @click="sidebar = false" aria-label="Close">×</button>
    </div>
    @if ($sideReading)
        @php($chats = auth()->user()->discussions()->with('turns')->where('reading_slug', $slug)->latest('id')->get())
        <div class="bas-sidebar-new">
            <a href="{{ route('readings.show', $slug) }}" class="rp-btn rp-btn-solid bas-new-thread"><span aria-hidden="true">+</span> New</a>
            <span class="bas-meta">on {{ $sideReading->author }} ({{ $sideReading->year }})</span>
        </div>
        @if ($chats->isEmpty())
            <p class="bas-meta px-3">No threads on this reading yet.</p>
        @else
            <ul>
                @foreach ($chats as $d)
                    @php($att = $d->attached())
                    <li>
                        <a href="{{ route('discussions.show', $d) }}" class="{{ $current?->is($d) ? 'is-current' : '' }}">
                            <span class="bas-sidebar-title">{{ $d->title() }}</span>
                            <span class="bas-sidebar-sub">{{ $d->created_at->timezone('Europe/Amsterdam')->format('j M') }} · {{ $d->isFinished() ? 'finished' : 'in progress' }}{{ $att ? ' · + '.implode(', ', array_map(fn ($a) => $a->author, $att)) : '' }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    @else
        @php($chats = auth()->user()->discussions()->with('turns')->latest('id')->limit(30)->get())
        <div class="bas-sidebar-new">
            <a href="{{ route('home') }}" class="rp-btn rp-btn-solid bas-new-thread"><span aria-hidden="true">+</span> New chat</a>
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
    @endif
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
