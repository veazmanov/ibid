{{-- The reading's table of contents, each heading a button: pick one or more to ask about. Needs a surrounding basPart with its parts. --}}
@php($sections = $reading->sections())
@php($base = min(array_column($sections, 'level')))
@php($labels = array_keys($reading->pages()))
@php($canOpen = $reading->transcriptionOpenTo(auth()->user()))
@php($unit = str_contains($reading->pageRange(), '§') ? 'paragraph' : 'page')
<section class="bas-toc" aria-labelledby="bas-toc-title">
    <h2 class="bas-h2" id="bas-toc-title">Contents</h2>
    <p class="bas-toc-intro">Pick what you want to discuss: one heading, several, or the whole text.</p>
    <button type="button" class="bas-toc-pick is-whole" x-bind:class="! label && 'is-on'" x-bind:aria-pressed="label ? 'false' : 'true'" @click="clear(); sync()">
        <span class="bas-toc-mark" aria-hidden="true"></span>
        <span class="bas-toc-title">The whole text</span>
        <span class="bas-meta">{{ \App\Readings\Cite::page($reading->pageRange(), \App\Readings\Reference::APA) }}</span>
    </button>
    <ol class="bas-toc-list">
        @foreach ($sections as $i => $s)
            @continue ($s['level'] !== $base)
            <li>
                <div class="bas-toc-row">
                    <button type="button" class="bas-toc-pick" x-bind:class="isPicked({{ $i }}) && 'is-on'" x-bind:aria-pressed="isPicked({{ $i }}) ? 'true' : 'false'" @click="toggle({{ $i }}); sync()">
                        <span class="bas-toc-mark" aria-hidden="true"></span>
                        <span class="bas-toc-title"><strong>{{ $s['name'] }}</strong>@if ($s['title'] !== '') {{ $s['title'] }}@endif</span>
                        <span class="bas-meta">{{ \App\Readings\Excerpt::span($reading, [$s['from'], $s['to']]) }}</span>
                    </button>
                    @if ($canOpen)<a class="bas-link bas-toc-read" href="{{ route('readings.text', $reading->slug) }}#{{ \Illuminate\Support\Str::slug($labels[$s['from']]) }}" aria-label="Read {{ $s['name'] }}">Read</a>@endif
                </div>
                @php($subs = collect($sections)->slice($i + 1)->takeWhile(fn ($x) => $x['level'] > $base))
                @if ($subs->isNotEmpty())
                    <div class="bas-toc-subs">
                        @foreach ($subs as $j => $sub)
                            <button type="button" class="bas-toc-sub" x-bind:class="isPicked({{ $j }}) && 'is-on'" x-bind:aria-pressed="isPicked({{ $j }}) ? 'true' : 'false'" x-bind:disabled="covered({{ $j }})" @click="toggle({{ $j }}); sync()"
                                aria-label="{{ $sub['name'] }}">{{ \Illuminate\Support\Str::after($sub['name'], $s['name'].', ') }}{{ $sub['title'] !== '' ? ' '.$sub['title'] : '' }} <span class="bas-meta">{{ \App\Readings\Excerpt::span($reading, [$sub['from'], $sub['to']]) }}</span></button>
                        @endforeach
                    </div>
                @endif
            </li>
        @endforeach
    </ol>
    <div class="bas-part-range">
        <span class="bas-meta">Or only some {{ $unit }}s: from</span>
        <select x-model.number="from" @change="if (to < from) to = from" class="bas-model-select" aria-label="From {{ $unit }}">@foreach ($labels as $i => $l)<option value="{{ $i }}">{{ $l }}</option>@endforeach</select>
        <span class="bas-meta">to</span>
        <select x-model.number="to" class="bas-model-select" aria-label="To {{ $unit }}">@foreach ($labels as $i => $l)<option value="{{ $i }}" x-bind:disabled="{{ $i }} < from">{{ $l }}</option>@endforeach</select>
        <button type="button" class="rp-btn" @click="add(); sync()">Add</button>
        <template x-for="(r, i) in ranges" :key="r.join('-')"><span class="bas-chip"><span x-text="span(r)"></span><button type="button" @click="ranges.splice(i, 1); sync()" x-bind:aria-label="'Remove ' + span(r)">×</button></span></template>
    </div>
</section>
{{-- Stays in view while picking, so the next step is never off screen. --}}
<div class="bas-toc-bar" x-show="label" x-cloak>
    <span class="bas-toc-bar-label"><span x-text="label"></span> <span class="bas-meta font-normal" x-text="sizeAndCost('ask')"></span></span>
    <button type="button" class="bas-link" @click="clear(); sync()">Clear</button>
    <button type="button" class="rp-btn rp-btn-solid" @click="mode = 'ask'; basFocus('bas-question')">Discuss this</button>
</div>
