{{--
    Which part of the reading to ask about: whole text, sections, or from one page (or paragraph) to another.
    Needs a surrounding basPart. $partsUrl: a JavaScript expression for the reading's parts.
--}}
<div class="bas-scope {{ ($compact ?? false) ? 'is-compact' : '' }}" role="group" aria-label="Which part of the text to ask about">
    <span class="bas-scope-label">Ask about</span>
    <button type="button" class="bas-scope-option" x-bind:class="! label && 'is-on'" x-bind:aria-pressed="label ? 'false' : 'true'" x-bind:disabled="saving" @click="whole()">The whole text</button>
    <button type="button" class="bas-scope-option" x-bind:class="label && 'is-on'" x-bind:aria-pressed="label ? 'true' : 'false'" x-bind:disabled="saving" @click="show({{ $partsUrl }})"
        title="Ibid then reads just that part, which also costs less.">
        <span x-text="label || 'Only a part…'">Only a part…</span>
        <span class="bas-scope-hint" x-text="label ? 'Change' : @js($hint ?? 'Pick sections, pages or paragraphs')">{{ $hint ?? 'Pick sections, pages or paragraphs' }}</span>
    </button>
</div>
<template x-teleport="body">
<div class="bas-modal" x-show="open" x-cloak @keydown.escape.window="open = false" role="dialog" aria-modal="true" aria-label="Pick a part of the text">
    <div class="bas-modal-backdrop" @click="open = false"></div>
    <div class="bas-modal-box">
        <div class="flex items-center justify-between gap-3 mb-3">
            <strong>Which part of the text?</strong>
            <button type="button" class="bas-link" @click="open = false">Close</button>
        </div>
        <p class="bas-meta mb-3">Ibid reads and answers from only what you pick. Pick nothing for the whole text.</p>
        <p class="bas-meta" x-show="loading">Loading…</p>
        <div x-show="! loading">
            <ul class="bas-part-list" x-show="sections.length">
                <template x-for="(s, i) in sections" :key="i">
                    <li x-bind:class="s.level > base && 'is-sub'"><label>
                        <input type="checkbox" x-bind:checked="ticked.includes(i) || covered(i)" x-bind:disabled="covered(i)" @change="toggle(i)">
                        <span><span x-text="s.name"></span><span x-show="s.title" x-text="'. ' + s.title"></span></span>
                        <span class="bas-meta" x-text="s.span"></span>
                    </label></li>
                </template>
            </ul>
            <div class="bas-part-range">
                <span class="bas-meta" x-text="sections.length ? 'Or from' : 'From'"></span>
                <select x-model.number="from" @change="touched = true; if (to < from) to = from" class="bas-model-select" aria-label="From"><template x-for="(l, i) in labels" :key="i"><option x-bind:value="i" x-text="l"></option></template></select>
                <span class="bas-meta">to</span>
                <select x-model.number="to" @change="touched = true" class="bas-model-select" aria-label="To"><template x-for="(l, i) in labels" :key="i"><option x-bind:value="i" x-text="l" x-bind:disabled="i < from"></option></template></select>
                <button type="button" class="rp-btn" @click="add()">Add</button>
            </div>
            <div class="flex flex-wrap gap-1 mt-2" x-show="ranges.length"><template x-for="(r, i) in ranges" :key="r.join('-')"><span class="bas-chip"><span x-text="span(r)"></span><button type="button" @click="ranges.splice(i, 1)" x-bind:aria-label="'Remove ' + span(r)">×</button></span></template></div>
        </div>
        <p class="rp-error mt-2" x-show="error" x-text="error"></p>
        <div class="flex items-center justify-end gap-3 mt-4">
            <button type="button" class="bas-link mr-auto" x-show="pairs().length" @click="clear()">Whole text</button>
            <button type="button" class="rp-btn rp-btn-solid" x-bind:disabled="loading" @click="apply()">Done</button>
        </div>
    </div>
</div>
</template>
