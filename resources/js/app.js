import Alpine from 'alpinejs';
import renderMathInElement from 'katex/contrib/auto-render';
import 'katex/dist/katex.min.css';

window.Alpine = Alpine;

// While Ibid writes: one plain line, honest about what is happening (no made-up page numbers).
// After a while, a second line says that a long wait is normal.
Alpine.data('basThinking', (pages, kind) => ({
    line: '',
    fading: false,
    init() {
        this.line = {
            first: 'Ibid is reading the text and writing the first question…',
            next: 'Ibid is writing the next question…',
            assess: 'Ibid is reading your answer against the text…',
            answer: 'Ibid is looking for the answer in the text…',
            find: 'Finding the passages in the text…',
        }[kind] ?? 'Ibid is writing…';
        this.timer = setTimeout(() => {
            this.fading = true;
            setTimeout(() => { this.line = 'Still working: a reply can take a minute.'; this.fading = false; }, 300);
        }, 25000);
    },
    destroy() {
        clearTimeout(this.timer);
    },
}));

// A chat's compose box: what the reader types is saved to the server as they
// go (after a 1.5s pause, at least every 15s, and when the tab is hidden), with
// a copy in localStorage for when the server can't be reached. The server
// clears it when the answer or question is sent.
// What each send will read and cost, with all its context (worked out on the
// server, in words and euros). What is typed is added to the cost.
const basCosts = {};
window.basCosts = (url) => (basCosts[url] ??= fetch(url, { headers: { Accept: 'application/json' } })
    .then((r) => (r.ok ? r.json() : {})).catch(() => ({})));
Alpine.data('basCost', (url) => ({
    costs: {},
    url,
    init() { this.load(this.url); },
    load(url) {
        this.url = url;
        window.basCosts(url).then((c) => { if (this.url === url) this.costs = c; });
    },
    // "5,200 words"
    size(kind) { return this.costs[kind]?.words ?? ''; },
    // "about €0.07", "under €0.01"
    // A file that isn't sent yet counts double: it is written to the cache.
    cost(kind, text = '', file = null) {
        const c = this.costs[kind];
        if (!c) return '';
        const eur = c.eur + ((text || '').trim().length + 2 * (file?.text.length ?? 0)) * c.eur_per_char;
        return eur < 0.01 ? 'under €0.01' : `about €${eur.toFixed(2)}`;
    },
    sizeAndCost(kind, text = '', file = null) { return [this.size(kind), this.cost(kind, text, file)].filter(Boolean).join(' · '); },
}));

// A .txt file's text, whatever it was saved as: UTF-8, UTF-16 (with its mark) or old Windows.
window.basDecode = (buffer) => {
    const b = new Uint8Array(buffer);
    const utf16 = b[0] === 0xff && b[1] === 0xfe ? 'utf-16le' : b[0] === 0xfe && b[1] === 0xff ? 'utf-16be' : null;
    if (utf16) return new TextDecoder(utf16).decode(buffer);
    try { return new TextDecoder('utf-8', { fatal: true }).decode(buffer); } catch { return new TextDecoder('windows-1252').decode(buffer); }
};

// The paperclip: pick other readings (up to five) to read alongside this one.
// On the reading page it fills form fields; in a chat it attaches at once (postUrl).
Alpine.data('basAttach', (items, postUrl = null, max = 5, initial = [], fileUrl = null) => ({
    items,
    open: false,
    q: '',
    picked: [...initial],
    init() { if (this.picked.length) this.$nextTick(() => this.$dispatch('bas-attach', this.slugs())); },
    max,
    error: '',
    get results() {
        const terms = this.q.toLowerCase().split(/\s+/).filter(Boolean);
        return this.items.filter((i) => !this.picked.some((p) => p.slug === i.slug)
            && terms.every((t) => `${i.label} ${i.title} ${i.collection}`.toLowerCase().includes(t))).slice(0, 30);
    },
    slugs() { return this.picked.map((p) => p.slug).join(','); },
    show() { this.open = true; this.q = ''; this.error = ''; this.$nextTick(() => this.$refs.search?.focus()); },
    async pick(item) {
        if (!postUrl) {
            if (this.picked.length >= this.max) { this.error = `At most ${this.max} readings in one chat.`; return; }
            this.picked.push(item);
            this.open = false;
            this.$dispatch('bas-attach', this.slugs());
            return;
        }
        const r = await fetch(postUrl, {
            method: 'POST',
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content ?? '' },
            body: JSON.stringify({ attach: item.slug }),
        });
        if (r.ok) return location.reload();
        const why = (await r.json().catch(() => ({}))).message;
        this.error = r.status === 422 && why ? why : 'That reading could not be attached. Please try again.';
    },
    // The reader's own .txt file of instructions or context, for this chat only:
    // { name, text }. Sent with the form; in a running chat, saved at once (fileUrl).
    file: null,
    maxChars: 50000,
    async addFile(input) {
        const f = input.files[0];
        input.value = '';
        this.error = '';
        if (!f) return;
        // Four bytes a character at most: don't read a huge file to find out it is too long.
        const text = f.size > this.maxChars * 4 ? null : window.basDecode(await f.arrayBuffer());
        if (text === null || text.length > this.maxChars) { this.error = `That file is too long: at most ${this.maxChars.toLocaleString('en-US')} characters. Add a longer text as your own reading instead.`; return; }
        if (text.includes('\0')) { this.error = 'That does not look like a plain-text file.'; return; }
        if (!text.trim()) { this.error = 'That file is empty.'; return; }
        if (fileUrl) return this.saveFile('PUT', { file_name: f.name, file_text: text });
        this.file = { name: f.name, text };
        this.open = false;
    },
    async removeFile() {
        if (fileUrl) return this.saveFile('DELETE');
        this.file = null;
    },
    async saveFile(method, body = {}) {
        const r = await fetch(fileUrl, {
            method,
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content ?? '' },
            body: JSON.stringify(body),
        }).catch(() => null);
        if (r?.ok) return location.reload();
        const why = r?.status === 422 ? (await r.json().catch(() => ({}))).message : null;
        this.error = why || 'That did not work. Please try again.';
    },
    remove(item) { this.picked = this.picked.filter((p) => p.slug !== item.slug); this.$dispatch('bas-attach', this.slugs()); },
}));

// Alpine shows an x-show box a moment after its state changes, and a hidden box can't take focus.
window.basFocus = (id, tries = 40) => {
    const el = document.getElementById(id);
    if (el.offsetParent === null || el.disabled) {
        if (tries > 0) setTimeout(() => window.basFocus(id, tries - 1), 25);
        return;
    }
    el.focus({ preventScroll: true });
    el.scrollIntoView({ behavior: 'smooth', block: 'center' });
};

// Which part of the reading to ask about: sections, or stretches of pages or
// paragraphs, as pairs of indexes ("19-32,47-60"; empty for the whole text).
// In a chat it is saved at once (postUrl); elsewhere it goes with the form.
Alpine.data('basPart', ({ label = '', initial = [], postUrl = null, parts = null } = {}) => ({
    open: false,
    loading: false,
    saving: false,
    error: '',
    url: null,
    labels: parts?.labels ?? [],
    sections: parts?.sections ?? [],
    ticked: [],
    ranges: [],
    from: 0,
    to: 0,
    touched: false, // a stretch chosen but not added yet
    label,
    value: initial.map((r) => r.join('-')).join(','),
    get base() { return Math.min(...this.sections.map((s) => s.level)); },
    async show(url) {
        this.open = true;
        this.error = '';
        if (this.url !== url) {
            this.loading = true;
            const data = await fetch(url, { headers: { Accept: 'application/json' } }).then((r) => (r.ok ? r.json() : null)).catch(() => null);
            this.loading = false;
            if (!data) { this.error = 'The sections could not be loaded. Please try again.'; return; }
            this.url = url;
            this.labels = data.labels;
            this.sections = data.sections;
        }
        // Start from what is picked now, so closing without Done changes nothing.
        this.clear();
        this.value.split(',').filter(Boolean).map((p) => p.split('-').map(Number)).forEach(([a, b]) => {
            const i = this.sections.findIndex((s) => s.from === a && s.to === b);
            if (i >= 0) this.ticked.push(i); else this.ranges.push([a, b]);
        });
    },
    // A part inside a ticked section comes with it.
    covered(i) {
        const s = this.sections[i];
        for (let j = i - 1, level = s.level; j >= 0; j--) {
            if (this.sections[j].level >= level) continue;
            if (this.ticked.includes(j)) return true;
            level = this.sections[j].level;
        }
        return false;
    },
    toggle(i) { this.ticked = this.ticked.includes(i) ? this.ticked.filter((t) => t !== i) : [...this.ticked, i].sort((a, b) => a - b); },
    add() {
        const r = [Math.min(this.from, this.to), Math.max(this.from, this.to)];
        if (!this.ranges.some((x) => x.join() === r.join())) this.ranges.push(r);
        this.touched = false;
    },
    isPicked(i) { return this.ticked.includes(i) || this.covered(i); },
    span([a, b]) { return a === b ? this.labels[a] : `${this.labels[a]} to ${this.labels[b]}`; },
    pairs() {
        return [...this.ticked.filter((i) => !this.covered(i)).map((i) => [this.sections[i].from, this.sections[i].to]), ...this.ranges];
    },
    clear() { this.ticked = []; this.ranges = []; this.touched = false; },
    // Back to the whole text in one click.
    whole() {
        if (this.value === '' && !this.label) return;
        this.clear();
        this.apply();
    },
    reset() {
        if (this.value === '' && !this.label) return;
        this.value = '';
        this.label = '';
        this.$dispatch('bas-part', '');
    },
    async apply() {
        // Done counts as Add for a stretch just chosen.
        if (this.touched) this.add();
        const value = this.pairs().map((r) => r.join('-')).join(',');
        if (postUrl) {
            this.saving = true;
            const r = await fetch(postUrl, {
                method: 'PUT',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content ?? '' },
                body: JSON.stringify({ excerpt: value }),
            }).catch(() => null);
            if (r?.ok) return location.reload();
            this.saving = false;
            this.error = 'That part could not be picked. Please try again.';
            return;
        }
        this.open = false;
        this.sync();
    },
    // What is picked now becomes the form's. The size and cost follow once the clicking stops.
    sync() {
        this.value = this.pairs().map((r) => r.join('-')).join(',');
        this.label = [...this.ticked.filter((i) => !this.covered(i)).map((i) => this.sections[i].name), ...this.ranges.map((x) => this.span(x))].join('; ');
        clearTimeout(this.telling);
        this.telling = setTimeout(() => this.$dispatch('bas-part', this.value), 500);
    },
}));

Alpine.data('basDraft', (initial, url) => ({
    text: initial,
    busy: false,
    saved: initial,
    state: '',
    changedAt: 0,
    savedAt: 0,
    key: 'ibid-draft:' + url,
    init() {
        try {
            const local = localStorage.getItem(this.key);
            if (local && local !== initial && local.length > initial.length) this.text = local;
        } catch (e) {}
        this.$watch('text', () => {
            this.changedAt = Date.now();
            try { localStorage.setItem(this.key, this.text); } catch (e) {}
        });
        this.timer = setInterval(() => {
            if (this.text === this.saved || this.busy) return;
            if (this.state === 'failed' && Date.now() - this.savedAt < 10000) return;
            if (Date.now() - this.changedAt >= 1500 || Date.now() - this.savedAt >= 15000) this.save();
        }, 1000);
        this.onHide = () => { if (document.visibilityState === 'hidden') this.save(true); };
        document.addEventListener('visibilitychange', this.onHide);
    },
    destroy() {
        clearInterval(this.timer);
        document.removeEventListener('visibilitychange', this.onHide);
    },
    save(leaving = false) {
        if (this.text === this.saved || this.state === 'saving' || this.busy) return;
        const text = this.text;
        this.state = 'saving';
        fetch(url, {
            method: 'PUT',
            keepalive: leaving && text.length < 60000,
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content ?? '',
            },
            body: JSON.stringify({ draft: text }),
        })
            .then((r) => { if (!r.ok) throw new Error(r.status); })
            .then(() => {
                this.saved = text;
                this.state = 'saved';
                if (this.text === text) try { localStorage.removeItem(this.key); } catch (e) {}
            })
            .catch(() => { this.state = 'failed'; })
            .finally(() => { this.savedAt = Date.now(); });
    },
    sending() {
        this.busy = true;
        try { localStorage.removeItem(this.key); } catch (e) {}
    },
    status() {
        if (this.text.trim() === '') return 'Saved as you type ·';
        if (this.state === 'saving') return 'Saving… ·';
        if (this.state === 'failed') return 'Not saved yet, retrying ·';
        if (this.text === this.saved) return 'Saved ·';
        return '';
    },
}));

// The landing page's sample exchange: each message fades in as it scrolls into view.
// Course pages: filter the readings by their references as you type. Every word (or "quoted phrase") must match.
Alpine.data('basRefSearch', (initial) => ({
    q: initial || '',
    fold(text) {
        return text.normalize('NFKD').replace(/[\u0300-\u036f]/g, '')
            .replace(/[‘’]/g, "'").replace(/[“”]/g, '"').replace(/[–—]/g, '-')
            .replace(/\s+/g, ' ').toLowerCase();
    },
    terms() {
        return [...this.q.matchAll(/"([^"]+)"|(\S+)/g)].map((m) => this.fold((m[1] ?? m[2]).trim())).filter((t) => t !== '');
    },
    matches(ref) {
        const terms = this.terms();
        return terms.every((t) => ref.includes(t));
    },
    has(section) {
        return [...section.querySelectorAll('[data-ref]')].some((li) => this.matches(li.dataset.ref));
    },
}));

// The landing tagline's last words take turns: each fades out upwards and the next comes in from below.
Alpine.data('basRotate', (roles) => ({
    index: 0,
    out: false,
    get role() {
        return roles[this.index];
    },
    init() {
        if (roles.length < 2) {
            return;
        }
        setInterval(() => {
            this.out = true;
            setTimeout(() => {
                this.index = (this.index + 1) % roles.length;
                this.out = false;
            }, 450);
        }, 4000);
    },
}));

Alpine.data('basReveal', () => ({
    init() {
        const items = this.$el.querySelectorAll('.bas-reveal');
        if (!('IntersectionObserver' in window)) {
            items.forEach((el) => el.classList.add('is-in'));
            return;
        }
        // A message that comes into view brings in every earlier one too, so a fast scroll never leaves gaps.
        const list = [...items];
        const seen = new IntersectionObserver((entries) => {
            entries.forEach((entry) => {
                if (entry.isIntersecting || entry.boundingClientRect.top < 0) {
                    list.slice(0, list.indexOf(entry.target) + 1).forEach((el) => {
                        el.classList.add('is-in');
                        seen.unobserve(el);
                    });
                }
            });
        }, { rootMargin: '0px 0px -15% 0px' });
        items.forEach((el) => seen.observe(el));
    },
}));

// Rename a chat in place. An empty name restores the automatic one.
Alpine.data('basRename', (title, url) => ({
    title,
    draft: '',
    editing: false,
    edit() {
        this.draft = this.title;
        this.editing = true;
        this.$nextTick(() => this.$refs.input.select());
    },
    async save() {
        const r = await fetch(url, {
            method: 'PATCH',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content ?? '' },
            body: JSON.stringify({ title: this.draft }),
        });
        if (r.ok) {
            this.title = (await r.json()).title;
            this.editing = false;
        }
    },
}));

// Keeps a half-written question in a box with no chat yet (the new-chat box,
// a reading's box) on the server, so it waits for the reader on any device.
window.basKeepDraft = (data, url) => {
    let saved = data.text, changedAt = 0, saving = false;
    data.draftState = '';
    Alpine.effect(() => { if (data.text !== saved) changedAt = Date.now(); });
    const save = (leaving = false) => {
        if (data.busy || saving || data.text === saved) return;
        const text = data.text;
        saving = true;
        data.draftState = 'Saving…';
        fetch(url, {
            method: 'PUT',
            keepalive: leaving && text.length < 60000,
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content ?? '' },
            body: JSON.stringify({ draft: text }),
        })
            .then((r) => { if (!r.ok) throw new Error(r.status); saved = text; data.draftState = text.trim() ? 'Draft saved' : ''; })
            .catch(() => { data.draftState = 'Draft not saved yet'; })
            .finally(() => { saving = false; });
    };
    setInterval(() => { if (changedAt && Date.now() - changedAt >= 1200) save(); }, 1000);
    document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'hidden') save(true); });
    if (saved.trim()) data.draftState = 'Draft saved';
};

Alpine.start();

// Ibid writes mathematical notation as TeX: $...$ inline, $$...$$ on its own line.
// Only text Ibid wrote is rendered (.bas-math), so dollar amounts elsewhere stay as they are.
const renderMath = (root = document) => root.querySelectorAll('.bas-math').forEach((el) => renderMathInElement(el, {
    delimiters: [
        { left: '$$', right: '$$', display: true },
        { left: '$', right: '$', display: false },
        { left: '\\(', right: '\\)', display: false },
    ],
    throwOnError: false,
}));
renderMath();

// Light/dark toggle: the choice is remembered; until then the system setting applies.
document.querySelectorAll('[data-theme-toggle]').forEach((button) => button.addEventListener('click', () => {
    const root = document.documentElement;
    const dark = root.dataset.theme
        ? root.dataset.theme === 'dark'
        : window.matchMedia('(prefers-color-scheme: dark)').matches;
    root.dataset.theme = dark ? 'light' : 'dark';
    try { localStorage.setItem('bas-theme', root.dataset.theme); } catch (e) {}
}));

// The discussion page: answers are sent without a reload, and whenever no
// question is open Ibid writes the next one in the background (on arrival,
// and right after an answer, while the explanation is being read).
const discussion = document.querySelector('[data-bas-discussion]');
if (discussion) {
    const token = document.querySelector('meta[name="csrf-token"]').content;
    const headers = { Accept: 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' };
    const chat = () => discussion.querySelector('#bas-chat');

    const nearBottom = () => window.innerHeight + window.scrollY >= document.body.scrollHeight - 160;

    const swap = (html, follow) => {
        const stick = follow ?? nearBottom();
        const before = chat().querySelectorAll('.bas-msg').length;
        chat().outerHTML = html;
        renderMath(chat());
        const msgs = chat().querySelectorAll('.bas-msg');
        msgs.forEach((m, i) => i >= before && m.classList.add('is-new'));
        const added = msgs[before];
        if (stick && added) added.scrollIntoView({ behavior: 'smooth', block: 'start' });
    };

    const showError = (message, settings) => {
        const typing = chat().querySelector('#bas-typing');
        const box = document.createElement('div');
        box.className = 'bas-msg is-bas';
        box.innerHTML = '<div class="bas-bubble bas-feedback is-wrong"><div class="bas-prose"></div><div class="mt-3 flex gap-3"></div></div>';
        box.querySelector('.bas-prose').textContent = message;
        const actions = box.querySelector('.flex');
        if (settings) {
            const link = document.createElement('a');
            link.href = discussion.dataset.settingsUrl;
            link.className = 'rp-btn rp-btn-solid';
            link.textContent = 'Go to Settings';
            actions.append(link);
        } else {
            const retry = document.createElement('button');
            retry.type = 'button';
            retry.className = 'rp-btn rp-btn-solid';
            retry.textContent = 'Try again';
            retry.addEventListener('click', () => { box.remove(); typing?.removeAttribute('hidden'); ask(); });
            actions.append(retry);
        }
        typing?.setAttribute('hidden', '');
        (typing ?? chat().lastElementChild).after(box);
    };

    let asking = false;
    const ask = async () => {
        if (asking || chat().dataset.pending !== '1') return;
        asking = true;
        try {
            const res = await fetch(discussion.dataset.nextUrl, { method: 'POST', headers });
            const data = await res.json().catch(() => ({}));
            if (res.status === 409) {
                // Someone (a reload, another tab) is already writing it: wait and look again.
                asking = false;
                return setTimeout(poll, 3000);
            }
            if (!res.ok) return showError(data.error ?? 'Ibid could not be reached just now. Please try again.', data.settings);
            swap(data.html);
        } catch (e) {
            showError('The connection dropped. Please try again.');
        } finally {
            asking = false;
        }
    };

    const poll = async () => {
        const res = await fetch(discussion.dataset.chatUrl, { headers }).catch(() => null);
        const data = res && await res.json().catch(() => null);
        if (!data) return setTimeout(poll, 5000);
        if (data.pending) {
            ask();
        } else {
            swap(data.html);
        }
    };

    // The form's own submit handler may already have disabled the button that was
    // pressed, and a disabled button is left out of the form data: add it back.
    const formData = (form, submitter) => {
        const data = new FormData(form);
        if (submitter?.name) data.set(submitter.name, submitter.value);
        return data;
    };

    discussion.addEventListener('submit', async (event) => {
        const form = event.target.closest('form[data-bas-async]');
        if (!form) return;
        event.preventDefault();
        const res = await fetch(form.action, { method: 'POST', headers, body: formData(form, event.submitter) }).catch(() => null);
        const data = res && await res.json().catch(() => null);
        if (!data?.html) return form.submit();
        swap(data.html, true);
        ask();
    });

    ask();
}

