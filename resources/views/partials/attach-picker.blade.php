{{-- The paperclip and its search box: attach other readings you have access to (up to five). Needs a surrounding basAttach. --}}
<div class="bas-modal" x-show="open" x-cloak @keydown.escape.window="open = false" role="dialog" aria-modal="true" aria-label="Attach a reading">
    <div class="bas-modal-backdrop" @click="open = false"></div>
    <div class="bas-modal-box">
        <div class="flex items-center justify-between gap-3 mb-3">
            <strong>Attach a reading</strong>
            <button type="button" class="bas-link" @click="open = false">Close</button>
        </div>
        <p class="bas-meta mb-3">{{ $pickerIntro ?? "Ibid reads it alongside this one, for comparing. Up to five per chat; once a chat has started they can't be removed, and every question then costs more tokens." }}</p>
        <input type="search" class="rp-input w-full" x-ref="search" x-model="q" placeholder="Type an author, title or collection…" aria-label="Search readings"
            @keydown.enter.prevent="results[0] && pick(results[0])">
        <ul class="bas-attach-list">
            <template x-for="item in results" :key="item.slug">
                <li><button type="button" @click="pick(item)">
                    <span><span x-text="item.label"></span>, <em x-text="item.title"></em></span>
                    <span class="bas-meta" x-text="item.collection"></span>
                </button></li>
            </template>
            <li class="bas-meta" x-show="results.length === 0">No reading matches.</li>
        </ul>
        {{-- Not in the library: add your own transcription. --}}
        <div class="bas-attach-add" x-bind:class="results.length === 0 && 'is-prominent'">
            <span class="bas-meta" x-show="results.length === 0">Not here? Add your own full transcription (.txt); it stays private to you.</span>
            <a href="{{ $addUrl ?? route('texts.index').'#add' }}" class="rp-btn" x-bind:class="results.length === 0 && 'rp-btn-solid'"><span aria-hidden="true">+</span> Add your own text</a>
        </div>
        <p class="rp-error mt-2" x-show="error" x-text="error"></p>
    </div>
</div>
