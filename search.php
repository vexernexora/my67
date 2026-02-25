<?php
// Tylko sprawdź czy plik istnieje — nie ładuj danych (mogą być 50MB+)
$hasLinks2 = file_exists(__DIR__ . '/links2.txt');
$hasLinks  = file_exists(__DIR__ . '/links.txt');
$hasData   = $hasLinks2 || $hasLinks;
?>
<!doctype html>
<html lang="pl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Wyszukiwarka</title>
    <style>
        * { margin:0; padding:0; box-sizing:border-box; -webkit-tap-highlight-color:transparent; }

        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: #000;
            color: #fff;
            min-height: 100vh;
            padding-bottom: 40px;
        }

        /* ── Sticky header ── */
        .search-header {
            position: sticky;
            top: 0;
            z-index: 100;
            background: #000;
            padding: 14px 16px 10px;
            border-bottom: 1px solid #1a1a1a;
        }
        .header-top {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 10px;
        }
        .back-btn {
            color: #00d4ff;
            text-decoration: none;
            font-size: 13px;
            white-space: nowrap;
            padding: 6px 10px;
            background: rgba(0,212,255,.08);
            border-radius: 10px;
        }
        h1 { font-size: 17px; flex: 1; }
        .db-label {
            font-size: 10px;
            color: #444;
            white-space: nowrap;
        }
        .db-label.cached { color: #555; }

        /* ── Search input ── */
        .search-wrap { position: relative; }
        .search-input {
            width: 100%;
            padding: 13px 44px 13px 16px;
            border-radius: 14px;
            border: 1px solid #222;
            background: #111;
            color: #fff;
            font-size: 15px;
            transition: border-color .2s, box-shadow .2s;
        }
        .search-input:focus {
            outline: none;
            border-color: rgba(0,212,255,.45);
            box-shadow: 0 0 0 3px rgba(0,212,255,.08);
        }
        .clear-btn {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: #555;
            font-size: 18px;
            cursor: pointer;
            display: none;
            line-height: 1;
            padding: 4px;
        }
        .clear-btn.visible { display: block; }

        /* ── Meta row ── */
        .search-meta {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-top: 8px;
            min-height: 22px;
            flex-wrap: wrap;
        }
        .result-count { font-size: 11px; color: #555; }
        .decoded-badge {
            font-size: 11px;
            padding: 3px 10px;
            border-radius: 99px;
            background: rgba(168,85,247,.15);
            color: #c084fc;
            border: 1px solid rgba(168,85,247,.2);
        }
        .spinner {
            width: 14px;
            height: 14px;
            border: 2px solid #222;
            border-top-color: #00d4ff;
            border-radius: 50%;
            animation: spin .6s linear infinite;
            display: none;
            flex-shrink: 0;
        }
        .spinner.active { display: inline-block; }
        @keyframes spin { to { transform: rotate(360deg); } }

        /* ── Results ── */
        .results-wrap { padding: 12px 16px 0; }

        .result-card {
            background: #111;
            border-radius: 14px;
            padding: 14px;
            margin-bottom: 10px;
            border: 1px solid #1a1a1a;
            transition: border-color .15s;
        }
        .result-card:hover { border-color: #2a2a2a; }

        .result-name {
            font-size: 15px;
            font-weight: 600;
            margin-bottom: 4px;
            line-height: 1.35;
            word-break: break-word;
        }
        .result-name mark {
            background: rgba(0,212,255,.22);
            color: #6ee7ff;
            border-radius: 3px;
            padding: 0 2px;
        }
        .result-channel {
            font-size: 11px;
            color: #666;
            margin-bottom: 4px;
        }
        .result-date {
            font-size: 10px;
            color: #444;
            margin-bottom: 8px;
        }
        .result-url {
            font-size: 11px;
            background: rgba(0,212,255,.07);
            padding: 8px 10px;
            border-radius: 10px;
            word-break: break-all;
        }
        .result-url a { color: #00d4ff; text-decoration: none; }
        .result-url a:hover { text-decoration: underline; }
        .result-img {
            width: 100%;
            max-height: 200px;
            object-fit: cover;
            border-radius: 10px;
            margin-top: 10px;
            background: #1a1a1a;
            display: block;
        }

        /* ── States ── */
        .state-box {
            text-align: center;
            padding: 60px 20px;
            color: #555;
        }
        .state-icon { font-size: 52px; margin-bottom: 16px; }
        .state-box h2 { font-size: 18px; margin-bottom: 8px; color: #444; }
        .state-box p { font-size: 13px; line-height: 1.6; }
        .state-hint {
            font-size: 11px;
            color: #333;
            margin-top: 12px;
            line-height: 1.7;
        }

        /* ── Load more ── */
        .load-more-wrap { padding: 16px; text-align: center; }
        .load-more-btn {
            padding: 12px 32px;
            background: rgba(255,255,255,.07);
            border: 1px solid #222;
            border-radius: 12px;
            color: #888;
            font-size: 13px;
            cursor: pointer;
            transition: background .15s, color .15s;
        }
        .load-more-btn:hover { background: rgba(255,255,255,.11); color: #bbb; }
        .load-more-btn:disabled { opacity: .35; cursor: default; }

        /* ── Cache rebuild notice ── */
        .cache-notice {
            margin: 0 16px 12px;
            padding: 10px 14px;
            background: rgba(168,85,247,.1);
            border: 1px solid rgba(168,85,247,.2);
            border-radius: 12px;
            font-size: 12px;
            color: #c084fc;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .cache-notice button {
            margin-left: auto;
            padding: 5px 12px;
            background: rgba(168,85,247,.3);
            border: none;
            border-radius: 8px;
            color: #fff;
            font-size: 11px;
            cursor: pointer;
            white-space: nowrap;
        }
    </style>
</head>
<body>
    <div class="search-header">
        <div class="header-top">
            <a href="index.php" class="back-btn">← Wróć</a>
            <h1>🔍 Wyszukiwarka</h1>
            <span class="db-label" id="dbLabel"></span>
        </div>
        <div class="search-wrap">
            <input id="searchInput" class="search-input" type="text"
                   placeholder="Szukaj po nazwie, kanale, URL…"
                   autocomplete="off" autocorrect="off" autocapitalize="off" spellcheck="false">
            <button class="clear-btn" id="clearBtn" title="Wyczyść">✕</button>
        </div>
        <div class="search-meta">
            <div class="spinner" id="spinner"></div>
            <div class="result-count" id="resultCount"></div>
            <div class="decoded-badge" id="decodedBadge" style="display:none"></div>
        </div>
    </div>

    <?php if (!$hasData): ?>
    <div class="cache-notice" id="cacheNotice" style="border-color:rgba(255,100,100,.3);background:rgba(255,100,100,.1);color:#f87171;">
        <span>⚠ Brak pliku links.txt / links2.txt — nie ma danych do przeszukania</span>
    </div>
    <?php else: ?>
    <div class="cache-notice" id="cacheNotice" style="display:none">
        <span>Pierwsze wyszukiwanie zbuduje cache (~kilka sekund)</span>
        <button onclick="rebuildCache()">Buduj teraz</button>
    </div>
    <?php endif; ?>

    <div class="results-wrap" id="resultsWrap">
        <div class="state-box" id="initialState">
            <div class="state-icon">🔍</div>
            <h2>Wpisz słowo kluczowe</h2>
            <p>Wyszukiwanie po nazwie, kanale lub URL</p>
            <div class="state-hint">
                Leet speak działa automatycznie:<br>
                <code>t33n → teen</code> &nbsp;·&nbsp; <code>ph0t0 → photo</code>
                &nbsp;·&nbsp; <code>@ss → ass</code><br>
                Wiele słów = zawęża wyniki (AND)
            </div>
        </div>
    </div>

    <div class="load-more-wrap" id="loadMoreWrap" style="display:none">
        <button class="load-more-btn" id="loadMoreBtn">Załaduj więcej</button>
    </div>

    <script>
        const API = 'search_api.php';
        let currentQuery   = '';
        let currentOffset  = 0;
        let totalResults   = 0;
        let isLoading      = false;
        let debounceTimer  = null;

        const searchInput  = document.getElementById('searchInput');
        const clearBtn     = document.getElementById('clearBtn');
        const spinner      = document.getElementById('spinner');
        const resultCount  = document.getElementById('resultCount');
        const decodedBadge = document.getElementById('decodedBadge');
        const resultsWrap  = document.getElementById('resultsWrap');
        const loadMoreWrap = document.getElementById('loadMoreWrap');
        const loadMoreBtn  = document.getElementById('loadMoreBtn');
        const initialState = document.getElementById('initialState');

        // ── Utils ──────────────────────────────────────────────────────────
        function esc(s) {
            return String(s || '')
                .replace(/&/g,'&amp;').replace(/</g,'&lt;')
                .replace(/>/g,'&gt;').replace(/"/g,'&quot;');
        }

        function highlight(text, rawQuery) {
            if (!rawQuery || !text) return esc(text);
            const words = rawQuery.trim().split(/\s+/).filter(w => w.length >= 2);
            let result  = esc(text);
            words.forEach(w => {
                const re = new RegExp(w.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'), 'gi');
                result   = result.replace(re, '<mark>$&</mark>');
            });
            return result;
        }

        // ── Render one card ────────────────────────────────────────────────
        function renderCard(item, rawQuery) {
            const card = document.createElement('div');
            card.className = 'result-card';

            let html = `<div class="result-name">${highlight(item.name || 'Bez nazwy', rawQuery)}</div>`;
            if (item.channel) {
                html += `<div class="result-channel">📡 ${esc(item.channel)}</div>`;
            }
            if (item.date) {
                html += `<div class="result-date">🗓 ${esc(item.date)}</div>`;
            }
            html += `<div class="result-url"><a href="${esc(item.url)}" target="_blank" rel="noopener noreferrer">${esc(item.url)}</a></div>`;
            card.innerHTML = html;

            if (item.image) {
                const img    = document.createElement('img');
                img.className = 'result-img';
                img.src       = item.image;
                img.alt       = item.name || '';
                img.loading   = 'lazy';
                img.onerror   = function() { this.style.display = 'none'; };
                card.appendChild(img);
            }

            return card;
        }

        // ── Render list ────────────────────────────────────────────────────
        function renderResults(items, rawQuery, total, append) {
            if (!append) {
                resultsWrap.innerHTML = '';
            }

            if (!items.length && !append) {
                resultsWrap.innerHTML = `
                    <div class="state-box">
                        <div class="state-icon">😔</div>
                        <h2>Brak wyników</h2>
                        <p>Spróbuj innego słowa lub skróconej frazy</p>
                    </div>`;
                resultCount.textContent = 'Brak wyników';
                return;
            }

            const frag = document.createDocumentFragment();
            items.forEach(item => frag.appendChild(renderCard(item, rawQuery)));
            resultsWrap.appendChild(frag);
        }

        // ── API call ───────────────────────────────────────────────────────
        async function doSearch(query, offset) {
            if (isLoading) return;
            isLoading = true;
            spinner.classList.add('active');
            loadMoreBtn.disabled = true;

            try {
                const params = new URLSearchParams({ q: query, offset });
                const res    = await fetch(`${API}?${params}`);
                if (!res.ok) throw new Error('HTTP ' + res.status);
                const data   = await res.json();

                // Stale check
                if (query !== currentQuery) return;

                // Błąd pliku
                if (data.error === 'no_file') {
                    resultCount.textContent = '⚠ Brak pliku z danymi';
                    return;
                }

                // Decoded query badge
                if (data.decoded) {
                    decodedBadge.textContent  = `→ ${data.decoded}`;
                    decodedBadge.style.display = '';
                } else {
                    decodedBadge.style.display = 'none';
                }

                const isAppend = offset > 0;
                totalResults   = data.total;
                currentOffset  = offset + (data.results || []).length;

                renderResults(data.results || [], query, data.total, isAppend);

                // Update count
                if (data.total === 0) {
                    resultCount.textContent = '';
                } else if (data.hasMore) {
                    resultCount.textContent = `Pokazano ${currentOffset} z ${data.total}`;
                } else {
                    resultCount.textContent = `Znaleziono: ${data.total}`;
                }

                // Load more button
                if (data.hasMore) {
                    loadMoreWrap.style.display = '';
                    loadMoreBtn.disabled       = false;
                    loadMoreBtn.textContent    = `Załaduj więcej (${data.total - currentOffset} zostało)`;
                } else {
                    loadMoreWrap.style.display = 'none';
                }

            } catch (e) {
                if (query === currentQuery) {
                    resultCount.textContent = '⚠ Błąd wyszukiwania';
                }
            } finally {
                isLoading = false;
                spinner.classList.remove('active');
            }
        }

        // ── Show initial state ─────────────────────────────────────────────
        function showInitial() {
            resultsWrap.innerHTML = '';
            resultsWrap.appendChild(initialState);
            initialState.style.display = '';
            loadMoreWrap.style.display = 'none';
            resultCount.textContent    = '';
            decodedBadge.style.display = 'none';
        }

        // ── Rebuild cache ──────────────────────────────────────────────────
        async function rebuildCache() {
            const notice = document.getElementById('cacheNotice');
            if (notice) notice.innerHTML = '<span>⏳ Budowanie cache… (może potrwać kilka sekund)</span>';
            try {
                const res  = await fetch(API + '?rebuild=1');
                const data = await res.json();
                if (data.success) {
                    document.getElementById('dbLabel').textContent = data.total.toLocaleString('pl') + ' rek.';
                    if (notice) notice.remove();
                }
            } catch(e) {
                if (notice) notice.innerHTML = '<span>⚠ Błąd budowania cache</span>';
            }
        }

        // ── Events ─────────────────────────────────────────────────────────
        searchInput.addEventListener('input', () => {
            const q = searchInput.value.trim();
            clearBtn.classList.toggle('visible', q.length > 0);
            clearTimeout(debounceTimer);

            if (!q) {
                currentQuery = '';
                showInitial();
                return;
            }

            debounceTimer = setTimeout(() => {
                currentQuery  = q;
                currentOffset = 0;
                doSearch(q, 0);
            }, 280);
        });

        clearBtn.addEventListener('click', () => {
            searchInput.value = '';
            clearBtn.classList.remove('visible');
            currentQuery = '';
            showInitial();
            searchInput.focus();
        });

        loadMoreBtn.addEventListener('click', () => {
            if (!currentQuery || isLoading) return;
            doSearch(currentQuery, currentOffset);
        });

        document.addEventListener('keydown', e => {
            if (e.key === 'Escape') {
                searchInput.value = '';
                clearBtn.classList.remove('visible');
                currentQuery = '';
                showInitial();
            } else if (e.key.length === 1 && !e.ctrlKey && !e.metaKey) {
                const tag = document.activeElement.tagName;
                if (tag !== 'INPUT' && tag !== 'TEXTAREA' && tag !== 'BUTTON') {
                    searchInput.focus();
                }
            }
        });

        searchInput.focus();

        // ── Załaduj info o bazie w tle ─────────────────────────────────────
        (async () => {
            try {
                const res  = await fetch(API + '?info=1');
                const data = await res.json();
                const lbl  = document.getElementById('dbLabel');
                if (data.total > 0) {
                    lbl.textContent = data.total.toLocaleString('pl') + ' rek.';
                }
                // Pokaż baner cache jeśli jeszcze nie zbudowany
                const notice = document.getElementById('cacheNotice');
                if (notice && !data.cached && data.total > 0) {
                    notice.style.display = '';
                }
            } catch(e) { /* ignore */ }
        })();
    </script>
</body>
</html>
