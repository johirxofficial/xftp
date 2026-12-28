/* FTP File Hunter — front-end behaviour
   No dependencies. Everything here is progressive enhancement on top of
   server-rendered pages. */
(function () {
    'use strict';

    var $ = function (sel, ctx) { return (ctx || document).querySelector(sel); };
    var $$ = function (sel, ctx) { return Array.prototype.slice.call((ctx || document).querySelectorAll(sel)); };

    var KEY_MYLIST = 'ctg.mylist.v1';
    var KEY_CONTINUE = 'ctg.continue.v1';
    var PROGRESS_PREFIX = 'ctg.progress.';

    /* ---------- Small helpers ------------------------------------------- */

    function esc(value) {
        return String(value == null ? '' : value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function readJson(key, fallback) {
        try {
            var raw = window.localStorage.getItem(key);
            if (!raw) { return fallback; }
            var parsed = JSON.parse(raw);
            return parsed == null ? fallback : parsed;
        } catch (err) {
            return fallback;
        }
    }

    function writeJson(key, value) {
        try {
            window.localStorage.setItem(key, JSON.stringify(value));
            return true;
        } catch (err) {
            return false;
        }
    }

    function removeKey(key) {
        try { window.localStorage.removeItem(key); } catch (err) { /* ignore */ }
    }

    function formatTime(seconds) {
        seconds = Math.max(0, Math.floor(Number(seconds) || 0));
        var h = Math.floor(seconds / 3600);
        var m = Math.floor((seconds % 3600) / 60);
        var s = seconds % 60;
        var mm = String(m).padStart(2, '0');
        var ss = String(s).padStart(2, '0');
        return h > 0 ? h + ':' + mm + ':' + ss : mm + ':' + ss;
    }

    function formatRemaining(seconds) {
        seconds = Math.max(0, Math.round(Number(seconds) || 0));
        if (seconds < 60) { return seconds + 's left'; }
        var h = Math.floor(seconds / 3600);
        var m = Math.round((seconds % 3600) / 60);
        if (m === 60) { h += 1; m = 0; }
        if (h > 0) { return h + 'h' + (m > 0 ? ' ' + m + 'm' : '') + ' left'; }
        return m + 'm left';
    }

    // The original file server keeps its historical, src-less keys; entries
    // saved before multi-source support resolve to the same source.
    var ORIGIN_SOURCE = (window.CTG_CONFIG && window.CTG_CONFIG.originSource) || 'ctgfun';

    function srcOf(value) {
        return value || ORIGIN_SOURCE;
    }

    function itemKey(path, src) {
        return srcOf(src) + '\u0001' + (path || '');
    }

    function titleUrl(path, src) {
        return 'title.php?path=' + encodeURIComponent(path) + (src ? '&src=' + encodeURIComponent(src) : '');
    }

    function cueSvg(size) {
        size = size || 20;
        return '<svg class="cue" width="' + size + '" height="' + size + '" viewBox="0 0 24 24" aria-hidden="true" focusable="false">' +
            '<circle cx="12" cy="12" r="8.25" fill="none" stroke="currentColor" stroke-width="1.6"/>' +
            '<circle cx="15.3" cy="8.7" r="2.2" fill="currentColor"/></svg>';
    }

    function iconSvg(name, size) {
        size = size || 16;
        var paths = {
            bookmark: '<path d="M6 4h12v16l-6-4-6 4V4Z"/>',
            'bookmark-check': '<path d="M6 4h12v16l-6-4-6 4V4Z"/><path d="m9.2 9.8 1.9 1.9 3.8-3.8"/>'
        };
        return '<svg class="icon" width="' + size + '" height="' + size + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' + (paths[name] || '') + '</svg>';
    }

    function fallbackHtml(title, year) {
        return '<div class="poster-fallback" aria-hidden="true">' +
            '<span class="poster-fallback__cue">' + cueSvg(20) + '</span>' +
            '<span class="poster-fallback__title">' + esc(title || 'Untitled') + '</span>' +
            (year ? '<span class="poster-fallback__year">' + esc(year) + '</span>' : '') +
            '</div>';
    }

    function posterHtml(poster, title, year, extra) {
        return '<div class="poster">' + fallbackHtml(title, year) +
            (poster ? '<img class="poster__img" src="' + esc(poster) + '" alt="Poster for ' + esc(title) + '" loading="lazy" decoding="async" data-poster-img>' : '') +
            (extra || '') + '</div>';
    }

    /* ---------- Mobile menu --------------------------------------------- */

    (function initMenu() {
        var btn = $('[data-menu-btn]');
        var nav = $('#mobileNav');
        if (!btn || !nav) { return; }

        function setOpen(open) {
            nav.hidden = !open;
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
            btn.setAttribute('aria-label', open ? 'Close menu' : 'Open menu');
        }

        btn.addEventListener('click', function () {
            setOpen(nav.hidden);
        });

        nav.addEventListener('click', function (event) {
            if (event.target.closest('a')) { setOpen(false); }
        });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && !nav.hidden) {
                setOpen(false);
                btn.focus();
            }
        });

        document.addEventListener('click', function (event) {
            if (!nav.hidden && !nav.contains(event.target) && !btn.contains(event.target)) {
                setOpen(false);
            }
        });
    })();

    /* ---------- Broken image fallbacks --------------------------------- */

    window.addEventListener('error', function (event) {
        var el = event.target;
        if (!el || el.tagName !== 'IMG') { return; }

        if (el.hasAttribute('data-poster-img')) {
            el.remove();
            return;
        }

        if (el.hasAttribute('data-bg-img')) {
            var fallback = el.getAttribute('data-fallback');
            if (fallback && !el.hasAttribute('data-fallback-tried')) {
                el.setAttribute('data-fallback-tried', '1');
                el.src = fallback;
            } else {
                el.remove();
            }
        }
    }, true);

    /* ---------- Header search suggestions ------------------------------ */

    (function initSuggest() {
        var form = $('[data-site-search]');
        if (!form) { return; }
        var input = $('[data-search-input]', form);
        var panel = $('[data-search-suggest]', form);
        if (!input || !panel) { return; }

        var timer = null;
        var controller = null;
        var items = [];
        var activeIndex = -1;
        var lastQuery = '';

        function close() {
            panel.hidden = true;
            panel.innerHTML = '';
            input.setAttribute('aria-expanded', 'false');
            input.removeAttribute('aria-activedescendant');
            items = [];
            activeIndex = -1;
        }

        function setActive(index) {
            activeIndex = index;
            items.forEach(function (item, i) {
                item.classList.toggle('is-active', i === index);
                item.setAttribute('aria-selected', i === index ? 'true' : 'false');
            });
            if (index >= 0 && items[index]) {
                input.setAttribute('aria-activedescendant', items[index].id);
                items[index].scrollIntoView({ block: 'nearest' });
            } else {
                input.removeAttribute('aria-activedescendant');
            }
        }

        function render(query, data) {
            var list = (data && Array.isArray(data.items)) ? data.items : [];
            var html = '';
            if (!list.length) {
                html += '<div class="suggest-empty">No titles found for &ldquo;' + esc(query) + '&rdquo;. Press Enter to search every shelf.</div>';
            } else {
                list.forEach(function (item, i) {
                    var metaBits = [];
                    if (item.year) { metaBits.push(item.year); }
                    if (item.label) { metaBits.push(item.label); }
                    html += '<a class="suggest-item" role="option" aria-selected="false" id="searchSuggest' + i + '" href="' + esc(item.url) + '">' +
                        '<span class="suggest-item__title">' + esc(item.title) + '</span>' +
                        '<span class="suggest-item__meta">' + esc(metaBits.join(' · ')) + '</span>' +
                        '<span class="suggest-item__type">' + (item.kind === 'series' ? 'Series' : 'Film') + '</span>' +
                        '</a>';
                });
            }
            html += '<a class="suggest-foot" href="search.php?q=' + encodeURIComponent(query) + '"><span>See all results for &ldquo;' + esc(query) + '&rdquo;</span><span>Enter &crarr;</span></a>';
            panel.innerHTML = html;
            panel.hidden = false;
            input.setAttribute('aria-expanded', 'true');
            items = $$('.suggest-item', panel);
            activeIndex = -1;
            items.forEach(function (item) {
                item.addEventListener('mousemove', function () {
                    var idx = items.indexOf(item);
                    if (idx !== activeIndex) { setActive(idx); }
                });
            });
        }

        function fetchSuggestions(query) {
            if (controller) { controller.abort(); }
            var ctrl = ('AbortController' in window) ? new AbortController() : null;
            controller = ctrl;
            var url = 'api/suggest.php?q=' + encodeURIComponent(query);
            fetch(url, ctrl ? { signal: ctrl.signal, headers: { 'Accept': 'application/json' } } : { headers: { 'Accept': 'application/json' } })
                .then(function (res) { return res.ok ? res.json() : null; })
                .then(function (data) {
                    if (controller === ctrl) { controller = null; }
                    if (!data || input.value.trim() !== query) { return; }
                    render(query, data);
                })
                .catch(function (err) {
                    if (controller === ctrl) { controller = null; }
                    if (err && err.name === 'AbortError') { return; }
                    close();
                });
        }

        input.addEventListener('input', function () {
            var query = input.value.trim();
            window.clearTimeout(timer);
            if (query === lastQuery) {
                if (!query) { close(); }
                return;
            }
            lastQuery = query;
            if (query.length < 1) {
                close();
                return;
            }
            timer = window.setTimeout(function () { fetchSuggestions(query); }, 160);
        });

        input.addEventListener('keydown', function (event) {
            if (panel.hidden || !items.length) {
                if (event.key === 'Escape') { close(); }
                return;
            }
            if (event.key === 'ArrowDown') {
                event.preventDefault();
                setActive((activeIndex + 1) % items.length);
            } else if (event.key === 'ArrowUp') {
                event.preventDefault();
                setActive(activeIndex <= 0 ? items.length - 1 : activeIndex - 1);
            } else if (event.key === 'Enter' && activeIndex >= 0) {
                event.preventDefault();
                window.location.href = items[activeIndex].href;
            } else if (event.key === 'Escape') {
                event.preventDefault();
                close();
                input.blur();
            }
        });

        input.addEventListener('focus', function () {
            if (input.value.trim() !== '' && panel.hidden) {
                lastQuery = '';
                input.dispatchEvent(new Event('input'));
            }
        });

        form.addEventListener('submit', function () {
            close();
        });

        document.addEventListener('click', function (event) {
            if (!form.contains(event.target)) { close(); }
        });

        // "/" focuses the header search, like on a good docs site.
        document.addEventListener('keydown', function (event) {
            if (event.key !== '/' || event.metaKey || event.ctrlKey || event.altKey) { return; }
            var target = event.target;
            var tag = target && target.tagName ? target.tagName.toLowerCase() : '';
            if (tag === 'input' || tag === 'textarea' || tag === 'select' || (target && target.isContentEditable)) { return; }
            event.preventDefault();
            input.focus();
            input.select();
        });
    })();

    /* ---------- Copy buttons ------------------------------------------- */

    function copyText(text) {
        if (navigator.clipboard && window.isSecureContext) {
            return navigator.clipboard.writeText(text);
        }
        return new Promise(function (resolve, reject) {
            try {
                var area = document.createElement('textarea');
                area.value = text;
                area.setAttribute('readonly', '');
                area.style.position = 'fixed';
                area.style.top = '-1000px';
                area.style.opacity = '0';
                document.body.appendChild(area);
                area.select();
                var ok = document.execCommand('copy');
                document.body.removeChild(area);
                if (ok) { resolve(); } else { reject(new Error('copy failed')); }
            } catch (err) {
                reject(err);
            }
        });
    }

    document.addEventListener('click', function (event) {
        var btn = event.target.closest('[data-copy-url], [data-copy-player-url]');
        if (!btn) { return; }
        var text = btn.hasAttribute('data-copy-player-url')
            ? (btn.getAttribute('data-copy-value') || '')
            : window.location.href;
        if (!text) { return; }

        var label = btn.querySelector('[data-copy-label]');
        if (!label) { label = btn; }
        if (btn.dataset.copying === '1') { return; }
        var original = label.textContent;

        copyText(text).then(function () {
            btn.dataset.copying = '1';
            label.textContent = 'Copied';
            window.setTimeout(function () {
                label.textContent = original;
                delete btn.dataset.copying;
            }, 1800);
        }).catch(function () {
            label.textContent = 'Press Ctrl+C';
            window.setTimeout(function () { label.textContent = original; }, 1800);
        });
    });

    /* ---------- Bookmarking / My list ---------------------------------- */

    function loadMyList() {
        var list = readJson(KEY_MYLIST, []);
        if (!Array.isArray(list)) { return []; }
        return list.filter(function (entry) { return entry && typeof entry.path === 'string' && entry.path !== ''; });
    }

    function saveMyList(list) {
        writeJson(KEY_MYLIST, list);
        updateCounts(list.length);
    }

    function updateCounts(count) {
        $$('[data-mylist-count]').forEach(function (el) {
            el.textContent = String(count);
            el.hidden = count === 0;
        });
    }

    function parsePayload(btn) {
        try {
            var data = JSON.parse(btn.getAttribute('data-bookmark') || '');
            return data && data.path ? data : null;
        } catch (err) {
            return null;
        }
    }

    function applyBookmarkState() {
        var list = loadMyList();
        var savedKeys = {};
        list.forEach(function (entry) { savedKeys[itemKey(entry.path, entry.src)] = true; });

        $$('[data-bookmark]').forEach(function (btn) {
            var payload = parsePayload(btn);
            if (!payload) { return; }
            var saved = !!savedKeys[itemKey(payload.path, payload.src)];
            btn.setAttribute('aria-pressed', saved ? 'true' : 'false');
            var title = payload.title || 'this title';
            var label = btn.querySelector('.btn-bookmark__label');
            if (label) {
                label.textContent = saved ? 'In my list' : 'My list';
                btn.setAttribute('aria-label', saved ? 'Remove ' + title + ' from My list' : 'Save ' + title + ' to My list');
            } else {
                btn.setAttribute('aria-label', saved ? 'Remove ' + title + ' from My list' : 'Save ' + title + ' to My list');
            }
            btn.setAttribute('title', saved ? 'Remove from My list' : 'Save to My list');
        });

        updateCounts(list.length);
    }

    function renderMyList() {
        var grid = $('[data-mylist-grid]');
        if (!grid) { return; }
        var empty = $('[data-mylist-empty]');
        var total = $('[data-mylist-total]');
        var list = loadMyList().slice().sort(function (a, b) {
            return (Number(b.addedAt) || 0) - (Number(a.addedAt) || 0);
        });

        if (!list.length) {
            grid.innerHTML = '';
            if (empty) { empty.hidden = false; }
            if (total) { total.hidden = true; }
            return;
        }

        if (empty) { empty.hidden = true; }
        if (total) {
            total.hidden = false;
            total.textContent = list.length + (list.length === 1 ? ' title' : ' titles');
        }

        grid.innerHTML = list.map(function (item) {
            var metaBits = [item.kind === 'series' ? 'Series' : 'Film'];
            if (item.year) { metaBits.push(item.year); }
            if (item.rating) { metaBits.push(item.rating + ' IMDb'); }
            var payload = {
                path: item.path,
                src: item.src || '',
                title: item.title || 'Untitled',
                year: item.year || '',
                poster: item.poster || '',
                rating: item.rating || '',
                kind: item.kind || 'movie',
                label: item.label || ''
            };
            return '<article class="film-card" data-film-card>' +
                '<a class="film-card__link" href="' + esc(titleUrl(item.path, item.src || '')) + '">' +
                posterHtml(item.poster, item.title || 'Untitled', item.year || '') +
                '<div class="film-card__body">' +
                '<h3 class="film-card__title">' + esc(item.title || 'Untitled') + '</h3>' +
                '<p class="film-card__meta"><span>' + esc(metaBits.join(' · ')) + '</span>' +
                (item.label ? '<span class="film-card__aside">' + esc(item.label) + '</span>' : '') +
                '</p></div></a>' +
                '<button type="button" class="bookmark-btn film-card__mark" data-bookmark="' + esc(JSON.stringify(payload)) + '" aria-pressed="false" aria-label="Remove ' + esc(item.title || 'this title') + ' from My list" title="Remove from My list">' +
                iconSvg('bookmark', 16).replace('class="icon"', 'class="icon bookmark-btn__off"') +
                iconSvg('bookmark-check', 16).replace('class="icon"', 'class="icon bookmark-btn__on"') +
                '</button></article>';
        }).join('');

        applyBookmarkState();
    }

    function toggleBookmark(btn) {
        var payload = parsePayload(btn);
        if (!payload) { return; }
        var list = loadMyList();
        var wantedKey = itemKey(payload.path, payload.src);
        var index = -1;
        for (var i = 0; i < list.length; i++) {
            if (itemKey(list[i].path, list[i].src) === wantedKey) { index = i; break; }
        }
        if (index >= 0) {
            list.splice(index, 1);
        } else {
            list.push({
                path: payload.path,
                src: payload.src || '',
                title: payload.title || '',
                year: payload.year || '',
                poster: payload.poster || '',
                rating: payload.rating || '',
                kind: payload.kind || 'movie',
                label: payload.label || '',
                addedAt: Date.now()
            });
        }
        saveMyList(list);
        applyBookmarkState();
        renderMyList();
        document.dispatchEvent(new CustomEvent('ctg:bookmarks-changed'));
    }

    document.addEventListener('click', function (event) {
        var btn = event.target.closest('[data-bookmark]');
        if (!btn) { return; }
        event.preventDefault();
        toggleBookmark(btn);
    });

    window.addEventListener('storage', function (event) {
        if (event.key === KEY_MYLIST) {
            applyBookmarkState();
            renderMyList();
        }
        if (event.key === KEY_CONTINUE) {
            renderContinue();
        }
    });

    /* ---------- Continue watching -------------------------------------- */

    function loadContinue() {
        var data = readJson(KEY_CONTINUE, {});
        return (data && typeof data === 'object' && !Array.isArray(data)) ? data : {};
    }

    function saveContinue(data) {
        writeJson(KEY_CONTINUE, data);
    }

    function renderContinue() {
        var sections = $$('#continueSection, [data-continue-section]');
        var grids = $$('[data-continue-grid]');
        if (!grids.length) { return; }

        var data = loadContinue();
        var entries = Object.keys(data).map(function (key) { return data[key]; }).filter(function (entry) {
            if (!entry || !entry.watch || !entry.file) { return false; }
            var t = Number(entry.currentTime) || 0;
            if (t < 3) { return false; }
            var d = Number(entry.duration) || 0;
            if (d > 0 && t / d >= 0.96) { return false; }
            return true;
        }).sort(function (a, b) {
            return (Number(b.updatedAt) || 0) - (Number(a.updatedAt) || 0);
        }).slice(0, 6);

        var hasEntries = entries.length > 0;
        sections.forEach(function (section) { section.hidden = !hasEntries; });

        var html = entries.map(function (entry) {
            var title = entry.title || 'Untitled';
            var d = Number(entry.duration) || 0;
            var t = Number(entry.currentTime) || 0;
            var percent = d > 0 ? Math.max(1, Math.min(100, Math.round((t / d) * 100))) : 0;
            var remaining = d > t ? formatRemaining(d - t) : 'Resume';
            var metaBits = [];
            if (entry.episode) { metaBits.push(entry.episode); } else { metaBits.push(entry.kind === 'series' ? 'Series' : 'Film'); }
            if (entry.year) { metaBits.push(entry.year); }
            if (entry.rating) { metaBits.push(entry.rating + ' IMDb'); }
            var aside = entry.episodeName || remaining;
            var chip = '<p class="progress-chip"><span class="progress-chip__track"><span class="progress-chip__fill" style="width:' + percent + '%"></span></span><span class="progress-chip__label">' + esc(remaining) + '</span></p>';
            return '<article class="film-card continue-card">' +
                '<a class="film-card__link" href="' + esc(entry.watch) + '" aria-label="Resume ' + esc(title + (entry.episode ? ' ' + entry.episode : '')) + ' at ' + esc(formatTime(t)) + '">' +
                posterHtml(entry.poster, title, entry.year || '', chip) +
                '<div class="film-card__body">' +
                '<h3 class="film-card__title">' + esc(title) + '</h3>' +
                '<p class="film-card__meta"><span>' + esc(metaBits.join(' · ')) + '</span>' +
                '<span class="film-card__aside">' + esc(aside) + '</span></p>' +
                '</div></a></article>';
        }).join('');

        grids.forEach(function (grid) { grid.innerHTML = html; });
    }

    function storeContinueEntry(entry) {
        if (!entry || !entry.for) { return; }
        var data = loadContinue();
        data[entry.for] = entry;
        // Keep the history tidy.
        var keys = Object.keys(data);
        if (keys.length > 40) {
            keys.sort(function (a, b) { return (Number(data[b].updatedAt) || 0) - (Number(data[a].updatedAt) || 0); });
            keys.slice(40).forEach(function (k) { delete data[k]; });
        }
        saveContinue(data);
    }

    function removeContinueEntry(forKey) {
        var data = loadContinue();
        if (Object.prototype.hasOwnProperty.call(data, forKey)) {
            delete data[forKey];
            saveContinue(data);
        }
    }

    function clearContinue() {
        removeKey(KEY_CONTINUE);
        try {
            var doomed = [];
            for (var i = 0; i < window.localStorage.length; i++) {
                var key = window.localStorage.key(i);
                if (key && key.indexOf(PROGRESS_PREFIX) === 0) { doomed.push(key); }
            }
            doomed.forEach(function (key) { window.localStorage.removeItem(key); });
        } catch (err) { /* ignore */ }
        renderContinue();
        document.dispatchEvent(new CustomEvent('ctg:continue-cleared'));
    }

    document.addEventListener('click', function (event) {
        var btn = event.target.closest('[data-clear-continue]');
        if (!btn) { return; }
        clearContinue();
    });

    /* ---------- Auto-submit selects ------------------------------------ */

    document.addEventListener('change', function (event) {
        var select = event.target.closest('[data-auto-submit]');
        if (!select || !select.form) { return; }
        if (typeof select.form.requestSubmit === 'function') {
            select.form.requestSubmit();
        } else {
            select.form.submit();
        }
    });

    /* ---------- Watch page: player, resume, progress ------------------- */

    function initPlayer() {
        var video = $('[data-watch-player]');
        if (!video) { return; }

        var progressKey = video.getAttribute('data-progress-key') || '';
        var payload = {};
        try { payload = JSON.parse(video.getAttribute('data-progress') || '{}') || {}; } catch (err) { payload = {}; }

        var resumeBox = $('[data-resume-prompt]');
        var resumeTimeEl = $('[data-resume-time]');
        var resumeAccept = $('[data-resume-accept]');
        var resumeDismiss = $('[data-resume-dismiss]');
        var errorBox = $('[data-player-error]');
        var errorText = $('[data-player-error-text]');

        var lastSaved = 0;
        var ended = false;
        var pendingSeek = null;
        var playAfterSeek = false;

        function readSaved() {
            if (!progressKey) { return null; }
            var saved = readJson(progressKey, null);
            if (!saved || typeof saved !== 'object') { return null; }
            var t = Number(saved.t) || 0;
            var d = Number(saved.d) || 0;
            if (t < 5) { return null; }
            if (d > 0 && (t >= d - 10 || t / d >= 0.97)) { return null; }
            return { t: t, d: d };
        }

        function applyPendingSeek() {
            if (pendingSeek == null) { return; }
            var duration = Number.isFinite(video.duration) ? video.duration : 0;
            var target = pendingSeek;
            if (duration > 0) { target = Math.min(target, Math.max(0, duration - 2)); }
            pendingSeek = null;
            try { video.currentTime = target; } catch (err) { /* ignore */ }
            if (playAfterSeek) {
                playAfterSeek = false;
                var promise = video.play();
                if (promise && typeof promise.catch === 'function') { promise.catch(function () {}); }
            }
        }

        function persist(force) {
            if (ended || !progressKey) { return; }
            var t = Number(video.currentTime) || 0;
            var d = Number.isFinite(video.duration) ? Number(video.duration) : 0;
            if (t < 2 || d <= 0) { return; }
            var now = Date.now();
            if (!force && now - lastSaved < 4000) { return; }
            lastSaved = now;
            writeJson(progressKey, { t: t, d: d, updatedAt: now });
            storeContinueEntry({
                file: payload.file || '',
                for: payload.for || payload.file || progressKey,
                title: payload.title || '',
                year: payload.year || '',
                rating: payload.rating || '',
                poster: payload.poster || '',
                kind: payload.kind || 'movie',
                label: payload.label || '',
                episode: payload.episode || '',
                episodeName: payload.episodeName || '',
                watch: payload.watch || window.location.href,
                progressKey: progressKey,
                currentTime: t,
                duration: d,
                updatedAt: now
            });
        }

        function showError() {
            if (errorBox) { errorBox.hidden = false; }
            if (resumeBox) { resumeBox.hidden = true; }
        }

        // Offer to continue where the viewer stopped.
        var saved = readSaved();
        if (saved && resumeBox) {
            if (resumeTimeEl) { resumeTimeEl.textContent = formatTime(saved.t); }
            resumeBox.hidden = false;

            if (resumeAccept) {
                resumeAccept.addEventListener('click', function () {
                    pendingSeek = saved.t;
                    playAfterSeek = true;
                    resumeBox.hidden = true;
                    if (video.readyState >= 1) { applyPendingSeek(); }
                });
            }

            if (resumeDismiss) {
                resumeDismiss.addEventListener('click', function () {
                    resumeBox.hidden = true;
                    pendingSeek = null;
                    playAfterSeek = false;
                    removeKey(progressKey);
                    removeContinueEntry(payload.for || payload.file || progressKey);
                });
            }
        }

        video.addEventListener('loadedmetadata', function () {
            applyPendingSeek();
            if (errorBox) { errorBox.hidden = true; }
        });

        video.addEventListener('durationchange', function () {
            if (video.readyState >= 1) { applyPendingSeek(); }
        });

        video.addEventListener('timeupdate', function () {
            if (!video.paused && !ended) { persist(false); }
        });

        video.addEventListener('pause', function () {
            if (!ended) { persist(true); }
        });

        video.addEventListener('seeked', function () {
            if (!ended && !video.paused) { persist(true); }
        });

        video.addEventListener('play', function () {
            ended = false;
        });

        video.addEventListener('ended', function () {
            ended = true;
            removeKey(progressKey);
            removeContinueEntry(payload.for || payload.file || progressKey);
        });

        video.addEventListener('error', showError);
        $$('source', video).forEach(function (source) {
            source.addEventListener('error', function () {
                // Only surface the error when no alternative source can play.
                if (video.networkState === HTMLMediaElement.NETWORK_NO_SOURCE) { showError(); }
            });
        });

        function saveOnLeave() {
            if (!ended && !video.paused && video.currentTime > 2) {
                persist(true);
            } else if (!ended && video.currentTime > 2 && video.readyState >= 1) {
                persist(true);
            }
        }

        window.addEventListener('pagehide', saveOnLeave);
        window.addEventListener('beforeunload', saveOnLeave);
        document.addEventListener('visibilitychange', function () {
            if (document.visibilityState === 'hidden') { saveOnLeave(); }
        });

        document.addEventListener('ctg:continue-cleared', function () {
            pendingSeek = null;
            playAfterSeek = false;
            if (resumeBox) { resumeBox.hidden = true; }
            if (resumeAccept) { resumeAccept.disabled = true; }
        });
    }

    /* ---------- Boot --------------------------------------------------- */

    function boot() {
        applyBookmarkState();
        renderMyList();
        renderContinue();
        initPlayer();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }

    // Expose a tiny API for the sort select in older Safari and for debugging.
    window.FTPFileHunter = {
        reloadBookmarks: function () { applyBookmarkState(); renderMyList(); },
        reloadContinue: renderContinue
    };
})();
