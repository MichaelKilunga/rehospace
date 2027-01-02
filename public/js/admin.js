/* RehoSpace admin: actions and links work without reloading the page. Everything still works as plain
   links and forms when this file does not load. Pages that bring their own scripts load normally. */
(() => {
    'use strict';
    const $ = (s, r = document) => r.querySelector(s);
    const $$ = (s, r = document) => [...r.querySelectorAll(s)];
    const main = () => $('#a-main');
    const inside = document.body.classList.contains('a-in');
    const scripted = doc => !!doc.querySelector('#a-main script, #a-scripts script');
    const version = doc => doc.querySelector('meta[name="a-ver"]')?.content;
    // Signing in with an outside service, and files, always use the browser itself.
    const outside = u => /^\/admin\/(connect\/(tiktok|meta|linkedin|pinterest|google)\/?$|login|logout)/.test(u.pathname) || /\.csv$/.test(u.pathname);

    /* ---------- small messages ---------- */
    function toast(text, kind = 'ok') {
        const t = document.createElement('div');
        t.className = 'a-toast ' + kind;
        const i = document.createElement('i');
        i.className = 'fas ' + (kind === 'ok' ? 'fa-circle-check' : 'fa-circle-exclamation');
        const s = document.createElement('span');
        s.textContent = text;
        t.append(i, s);
        t.addEventListener('click', () => t.remove());
        $('#a-toasts').append(t);
        setTimeout(() => t.remove(), Math.min(12000, 3500 + text.length * 45));
    }
    function flashes() {
        $$('[data-flash]').forEach(f => {
            toast(f.textContent.trim(), f.dataset.flash);
            if (f.dataset.flash === 'ok' && f.textContent.length < 160) f.remove();
        });
    }
    function ask(text) {
        const d = $('#a-confirm');
        if (!d.showModal) return Promise.resolve(confirm(text));
        $('p', d).textContent = text;
        return new Promise(done => {
            const end = v => { d.onclick = d.onclose = null; if (d.open) d.close(); done(v); };
            d.onclick = e => { if (e.target === d) end(false); else if (e.target.closest('button')) end(e.target.closest('button').value === 'yes'); };
            d.onclose = () => end(false);
            d.showModal();
        });
    }

    /* ---------- loading a page into this one ---------- */
    let reading = null, sending = 0, shown = location.pathname + location.search;
    const busy = on => $('#a-progress').classList.toggle('on', on);

    async function runScripts() {
        for (const old of $$('#a-main script, #a-scripts script')) {
            const s = document.createElement('script');
            if (old.src) { await new Promise(ok => { s.onload = s.onerror = ok; s.src = old.src; old.replaceWith(s); }); }
            else { s.textContent = '{' + old.textContent + '\n}'; old.replaceWith(s); }
        }
    }

    function put(doc, url, { push = true, quiet = false } = {}) {
        const same = url.pathname === new URL(shown, location.origin).pathname;
        const open = same ? $$('#a-main details').map(d => d.open) : [];
        const y = scrollY;
        ['a-main', 'a-side', 'a-bottom', 'a-title', 'a-scripts'].forEach(id => {
            const now = document.getElementById(id), next = doc.getElementById(id);
            if (now && next) {
                const side = id === 'a-side' ? now.scrollTop : 0;
                now.replaceWith(document.adoptNode(next));
                if (side) document.getElementById(id).scrollTop = side;
            }
        });
        document.title = doc.title;
        const details = $$('#a-main details');
        if (details.length === open.length) details.forEach((d, i) => { if (open[i]) d.open = true; });
        const full = url.pathname + url.search;
        if (push && full !== location.pathname + location.search) history.pushState({}, '', full + url.hash);
        shown = full;
        document.body.classList.remove('a-menu');
        if (same) scrollTo(0, y); else if (!quiet) { scrollTo(0, 0); main().focus({ preventScroll: true }); }
        if (url.hash) document.getElementById(url.hash.slice(1))?.scrollIntoView();
        ready();
    }

    async function load(url, { form = null, push = true, quiet = false } = {}) {
        url = new URL(url, location.href);
        if (!form) { reading?.abort(); reading = new AbortController(); }
        const opts = { headers: { Accept: 'text/html' }, credentials: 'same-origin', signal: form ? undefined : reading.signal };
        if (form) Object.assign(opts, { method: 'POST', body: form });
        if (!quiet) busy(true);
        if (form) sending++;
        try {
            const res = await fetch(url, opts);
            const end = new URL(res.url || url);
            if (!res.redirected) end.hash = url.hash;
            if (res.status === 419 || end.pathname.startsWith('/admin/login')) { if (!quiet || form) location.assign('/admin/login'); return; }
            if (!res.ok) {
                if (!quiet) toast({ 403: 'You do not have access to that.', 404: 'That page was not found.', 422: 'That has already changed. The page is now up to date.', 429: 'Too many tries. Wait a little and try again.' }[res.status] || 'Something went wrong on the server. Nothing more was done.', 'bad');
                if (form && res.status === 422) load(location.href, { push: false, quiet: true });
                return;
            }
            if (!(res.headers.get('content-type') || '').includes('text/html')) {
                const a = document.createElement('a');
                a.href = URL.createObjectURL(await res.blob());
                a.download = (/filename="?([^";]+)/.exec(res.headers.get('content-disposition') || '') || [])[1] || 'file';
                a.click();
                return;
            }
            const doc = new DOMParser().parseFromString(await res.text(), 'text/html');
            if (quiet && typing()) return;
            const plain = !doc.getElementById('a-main') || !doc.body.classList.contains('a-in');
            if (plain || (!form && (scripted(doc) || version(doc) !== version(document)))) { if (!quiet) location.assign(end.href); return; }
            put(doc, end, { push, quiet });
            if (scripted(document)) await runScripts();
        } catch (e) {
            if (e.name !== 'AbortError' && !quiet) {
                toast(form ? 'No connection. Check whether it was saved before you press again.' : 'No connection. Check the internet and try again.', 'bad');
            }
        } finally {
            if (form) sending--;
            if (!quiet) busy(false);
        }
    }

    const typing = () => sending > 0 || !!$('dialog[open]') || (document.activeElement?.matches('input, textarea:not([readonly]), select') && main().contains(document.activeElement))
        || $$('#a-main textarea:not([readonly]), #a-main input:not([type=hidden]):not([type=checkbox]):not([type=radio])').some(f => f.value !== f.defaultValue);

    /* ---------- clicks and forms ---------- */
    document.addEventListener('click', e => {
        if (e.defaultPrevented || e.button || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
        const pick = e.target.closest('[data-pick]');
        if (pick) { e.preventDefault(); choose(pick.dataset.pick, true); return; }
        const copy = e.target.closest('[data-copy]');
        if (copy) { copyText(document.getElementById(copy.dataset.copy).value).then(() => blink(copy, 'Copied ✓')); return; }
        const share = e.target.closest('[data-share]');
        if (share) { shareIt(share); return; }
        if (e.target.closest('[data-menu]')) { document.body.classList.toggle('a-menu'); return; }
        if (e.target.closest('[data-theme-toggle]')) { theme(); return; }
        if (e.target.closest('[data-search]')) { palette(); return; }
        const a = e.target.closest('a[href]');
        if (!a || !inside || a.target || a.hasAttribute('download') || a.closest('[data-native]')) return;
        const u = new URL(a.href);
        if (u.origin !== location.origin || !/^\/admin(\/|$)/.test(u.pathname) || outside(u)) return;
        if (u.hash && u.pathname + u.search === location.pathname + location.search) return;
        if (scripted(document)) return;
        e.preventDefault();
        $('#a-cmd')?.close();
        load(u);
    });

    document.addEventListener('submit', async e => {
        const f = e.target, by = e.submitter;
        if (e.defaultPrevented || f.getAttribute('method') === 'dialog') return;
        const text = by?.dataset.confirm || f.dataset.confirm;
        const native = !inside || f.hasAttribute('data-native') || f.target || scripted(document) || outside(new URL(f.getAttribute('action') || '', location.href));
        if (text && !f.dataset.sure) {
            e.preventDefault();
            if (await ask(text)) { f.dataset.sure = '1'; f.requestSubmit(by || undefined); }
            return;
        }
        delete f.dataset.sure;
        if (native) return;
        e.preventDefault();
        if (f.dataset.busy) return;
        const data = new FormData(f);
        if (by?.name) data.append(by.name, by.value);
        const to = new URL(by?.getAttribute('formaction') || f.getAttribute('action') || '', location.href);
        if ((f.getAttribute('method') || 'get').toLowerCase() === 'get') {
            to.search = new URLSearchParams([...data].filter(([, v]) => v !== ''));
            load(to);
            return;
        }
        f.dataset.busy = '1';
        by?.classList.add('a-wait');
        await load(to, { form: data });
        delete f.dataset.busy;
        by?.classList.remove('a-wait');
    });

    // Filters apply as soon as something is chosen.
    document.addEventListener('change', e => { if (inside && e.target.matches('form.a-filters select')) e.target.form.requestSubmit(); });
    document.addEventListener('input', e => {
        if (!e.target.matches('[data-filter]')) return;
        const q = e.target.value.trim().toLowerCase();
        $$(e.target.dataset.filter + ' > *').forEach(x => { x.hidden = !x.textContent.toLowerCase().includes(q); });
    });
    addEventListener('popstate', () => { if (location.pathname + location.search !== shown) load(location.href, { push: false }); });

    /* ---------- Today: one post at a time ---------- */
    function choose(id, save) {
        if (!$('[data-panel="' + id + '"]')) return;
        $$('[data-panel]').forEach(p => { p.hidden = p.dataset.panel !== id; });
        $$('a[data-pick]').forEach(p => {
            const on = p.dataset.pick === id && p.classList.contains('t-item');
            p.classList.toggle('on', on);
            if (on) { p.setAttribute('aria-current', 'true'); p.parentElement.scrollTo({ left: p.offsetLeft - 16, behavior: save ? 'smooth' : 'auto' }); } else p.removeAttribute('aria-current');
        });
        if (save) {
            const u = new URL(location.href);
            u.searchParams.set('post', id);
            history.replaceState({}, '', u);
            shown = u.pathname + u.search;
            const top = $('.t-list')?.getBoundingClientRect().top ?? 0;
            if (top < 0) scrollBy({ top: top - 70 });
        }
    }

    async function copyText(text) {
        try { await navigator.clipboard.writeText(text); } catch (e) {
            const t = document.createElement('textarea');
            t.value = text; document.body.append(t); t.select(); document.execCommand('copy'); t.remove();
        }
    }
    function blink(b, text) {
        const s = $('span', b) || b;
        b.dataset.old ??= s.textContent;
        s.textContent = text;
        clearTimeout(b.blink);
        b.blink = setTimeout(() => { s.textContent = b.dataset.old; }, 1800);
    }

    /** Phones: hand the picture or video to the app itself, with the caption already copied. */
    const files = new Map();
    const canShare = () => { try { return navigator.canShare({ files: [new File(['x'], 'x.jpg', { type: 'image/jpeg' })] }); } catch (e) { return false; } };
    async function shareIt(b) {
        const text = document.getElementById(b.dataset.caption).value, url = b.dataset.share;
        copyText(text);
        try {
            if (!files.has(url)) {
                b.classList.add('a-wait');
                const blob = await (await fetch(url)).blob();
                files.set(url, new File([blob], url.split('/').pop().split('?')[0], { type: blob.type }));
                b.classList.remove('a-wait');
            }
            await navigator.share({ files: [files.get(url)], text });
        } catch (e) {
            b.classList.remove('a-wait');
            if (e.name === 'NotAllowedError') { const s = $('span', b) || b; s.textContent = 'Ready: tap again'; }
            else if (e.name !== 'AbortError') toast('Could not share. Use Download and Copy caption.', 'bad');
        }
    }

    /* ---------- search, theme ---------- */
    function palette() {
        const d = $('#a-cmd');
        if (!d || d.open) return;
        d.showModal();
        $('#a-cmd-q').value = '';
        results('');
    }
    function results(q) {
        const box = $('#a-cmd-list'), input = $('#a-cmd-q');
        box.textContent = '';
        const add = (href, icon, label) => {
            const a = document.createElement('a'), i = document.createElement('i'), s = document.createElement('span');
            a.href = href; i.className = icon; s.textContent = label; a.append(i, s); box.append(a);
        };
        const e = encodeURIComponent(q);
        $$('#a-side nav a').filter(a => $('span', a).textContent.toLowerCase().includes(q.toLowerCase())).forEach(a => add(a.getAttribute('href'), $('i', a).className, $('span', a).textContent));
        if (q && input.dataset.posts) add('/admin/posts?when=all&q=' + e, 'fas fa-calendar-days', 'Posts with “' + q + '”');
        if (q && input.dataset.leads) add('/admin/leads?q=' + e, 'fas fa-user-group', 'Leads with “' + q + '”');
        box.firstElementChild?.classList.add('on');
    }
    $('#a-cmd-q')?.addEventListener('input', e => results(e.target.value.trim()));
    $('#a-cmd')?.addEventListener('click', e => { if (e.target.id === 'a-cmd') e.target.close(); });
    $('#a-cmd')?.addEventListener('keydown', e => {
        const all = $$('#a-cmd-list a'), at = all.findIndex(a => a.classList.contains('on'));
        if (e.key === 'Enter') { e.preventDefault(); all[at]?.click(); }
        if (e.key !== 'ArrowDown' && e.key !== 'ArrowUp') return;
        e.preventDefault();
        all[at]?.classList.remove('on');
        const next = all[(at + (e.key === 'ArrowDown' ? 1 : all.length - 1)) % all.length];
        next?.classList.add('on');
        next?.scrollIntoView({ block: 'nearest' });
    });
    addEventListener('keydown', e => {
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); palette(); }
        if (e.key === 'Escape') document.body.classList.remove('a-menu');
    });
    function theme() {
        const el = document.documentElement;
        const dark = el.dataset.theme ? el.dataset.theme === 'dark' : matchMedia('(prefers-color-scheme: dark)').matches;
        el.dataset.theme = dark ? 'light' : 'dark';
        try { localStorage.setItem('a-theme', el.dataset.theme); } catch (e) {}
    }

    /* ---------- menu groups: the one you are in opens, and the ones you opened stay open ---------- */
    const kept = () => { try { return JSON.parse(localStorage.getItem('a-groups') || '[]'); } catch (e) { return []; } };
    function groups() {
        const open = kept();
        $$('#a-side details[data-group]').forEach(d => { if (open.includes(d.dataset.group)) d.open = true; });
    }
    document.addEventListener('click', e => {
        const d = e.target.closest('#a-side summary')?.parentElement;
        if (!d?.dataset.group) return;
        setTimeout(() => {
            const open = new Set(kept());
            d.open ? open.add(d.dataset.group) : open.delete(d.dataset.group);
            try { localStorage.setItem('a-groups', JSON.stringify([...open])); } catch (err) {}
        });
    });

    /* ---------- after every page ---------- */
    // A link to a folded part of the page (/admin#switches) opens it.
    function unfold() { const d = location.hash && document.getElementById(location.hash.slice(1)); if (d?.tagName === 'DETAILS') { d.open = true; d.scrollIntoView(); } }
    addEventListener('hashchange', unfold);
    function ready() {
        groups();
        unfold();
        flashes();
        if (canShare()) $$('[data-share]').forEach(b => { b.hidden = false; });
        const on = $('.t-item.on');
        if (on) choose(on.dataset.pick, false);
    }
    // A page that is waiting for something (a post going out) refreshes itself quietly.
    setInterval(() => {
        if (inside && !document.hidden && !scripted(document) && $('#a-main [data-live]') && !typing()) load(location.href, { push: false, quiet: true });
    }, 15000);
    ready();
})();
