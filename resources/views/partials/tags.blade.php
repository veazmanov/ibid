{{-- The reader's own tags on a reading (only they see them), and a box to change them. --}}
@php($mine = $tags ?? (auth()->user()->tagsByReading()[$slug] ?? []))
<div class="bas-tags" x-data="basTags(@js(route('readings.tags', $slug)), @js($mine))" @click.stop>
    <template x-for="t in tags" :key="t">
        <a class="bas-tag" :href="@js(url('/tags')) + '/' + encodeURIComponent(t)" x-text="t"></a>
    </template>
    <button type="button" class="bas-tag-add" x-show="! editing" @click="edit()" x-text="tags.length ? 'Edit tags' : '+ Tag'" title="Your own tags, to group readings by theme; only you see them"></button>
    <form x-show="editing" x-cloak @submit.prevent="save()" class="bas-tag-form">
        <input x-ref="box" x-model="text" class="rp-input" maxlength="1000" placeholder="Tags, separated by commas" aria-label="Your tags for this reading" @keydown.escape="editing = false">
        <button type="submit" class="rp-btn" :disabled="busy">Save</button>
    </form>
</div>
