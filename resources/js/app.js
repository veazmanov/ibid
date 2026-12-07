import Alpine from 'alpinejs';
import renderMathInElement from 'katex/contrib/auto-render';
import 'katex/dist/katex.min.css';

window.Alpine = Alpine;

// What Ibid is up to while a question is being written: rotating, page-specific status lines.
Alpine.data('basThinking', (pages, kind) => ({
    line: '',
    fading: false,
    init() {
        const page = () => pages.length ? pages[Math.floor(Math.random() * pages.length)] : 'the text';
        const opening = {
            first: ['Opening the text…', `Reading ${pages[0] ?? 'the first page'}…`],
            next: ['Thinking about what to ask next…'],
            assess: ['Reading your answer…', () => `Checking it against ${page()}…`, 'Finding the passage that settles it…'],
            answer: ['Reading your question…', () => `Looking for it on ${page()}…`, 'Finding the passages that answer it…'],
        }[kind] ?? [];
        const steps = [
            ...opening,
            () => `Rereading ${page()}…`,
            () => `Hunting for the exact words on ${page()}…`,
            () => `Checking a quotation against ${page()}…`,
            { assess: 'Writing the next question…', answer: 'Writing the answer…' }[kind] ?? 'Explaining why each answer is right or wrong…',
            'Almost there…',
        ];
        let i = 0;
        const show = () => {
            const step = steps[Math.min(i++, steps.length - 1)];
            this.line = typeof step === 'function' ? step() : step;
        };
        show();
        const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        this.timer = setInterval(() => {
            if (i >= steps.length) return; // stay on "Almost there…"
            if (reduced) return show();
            this.fading = true;
            setTimeout(() => { show(); this.fading = false; }, 300);
        }, 2600);
    },
    destroy() {
        clearInterval(this.timer);
    },
}));

// A chat's compose box: what the reader types is saved to the server as they
// go (after a 1.5s pause, at least every 15s, and when the tab is hidden), with
// a copy in localStorage for when the server can't be reached. The server
// clears it when the answer or question is sent.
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

    discussion.addEventListener('submit', async (event) => {
        const form = event.target.closest('form[data-bas-async]');
        if (!form) return;
        event.preventDefault();
        const res = await fetch(form.action, { method: 'POST', headers, body: new FormData(form) }).catch(() => null);
        const data = res && await res.json().catch(() => null);
        if (!data?.html) return form.submit();
        swap(data.html, true);
        ask();
    });

    ask();
}
