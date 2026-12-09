{{-- A thread's name, renamable in place by its owner. $d: the discussion; $link: link the name to the thread. --}}
<span class="bas-rename" x-data="basRename(@js($d->title()), @js(route('discussions.rename', $d)))">
    <span x-show="! editing">
        @if ($link ?? false)<a href="{{ route('discussions.show', $d) }}" x-text="title">{{ $d->title() }}</a>@else<span x-text="title">{{ $d->title() }}</span>@endif
        <button type="button" class="bas-rename-btn" @click="edit()" title="Rename this thread" aria-label="Rename this thread">✎</button>
    </span>
    <form x-show="editing" x-cloak @submit.prevent="save()" @keydown.escape="editing = false" class="bas-rename-form">
        <input type="text" x-model="draft" x-ref="input" maxlength="120" aria-label="Thread name" placeholder="Leave empty for the automatic name">
        <button type="submit" class="rp-btn rp-btn-solid">Save</button>
        <button type="button" class="rp-btn" @click="editing = false">Cancel</button>
    </form>
</span>
