<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Zarzadzanie</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: #000;
            color: #fff;
            min-height: 100vh;
            padding: 20px;
            padding-bottom: 100px;
        }

        .header {
            text-align: center;
            margin-bottom: 30px;
        }

        .header h1 {
            font-size: 24px;
            margin-bottom: 10px;
        }

        /* Stats Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 10px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: linear-gradient(135deg, #1a1a1a 0%, #0d0d0d 100%);
            border-radius: 15px;
            padding: 20px;
            text-align: center;
        }

        .stat-card.full {
            grid-column: span 2;
        }

        .stat-value {
            font-size: 32px;
            font-weight: bold;
            margin-bottom: 5px;
        }

        .stat-label {
            font-size: 12px;
            color: #888;
        }

        .stat-card.pending .stat-value { color: #00d4ff; }
        .stat-card.accepted .stat-value { color: #38ef7d; }
        .stat-card.rejected .stat-value { color: #ff416c; }

        /* Progress Bar */
        .progress-container {
            margin-bottom: 30px;
        }

        .progress-bar {
            height: 10px;
            background: #222;
            border-radius: 5px;
            overflow: hidden;
        }

        .progress-fill {
            height: 100%;
            background: linear-gradient(90deg, #11998e 0%, #38ef7d 100%);
            transition: width 0.3s ease;
        }

        .progress-label {
            text-align: center;
            margin-top: 10px;
            font-size: 14px;
            color: #888;
        }

        /* Sections */
        .section {
            background: #111;
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 20px;
        }

        .section-title {
            font-size: 16px;
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .section-title span {
            font-size: 20px;
        }

        /* Form Elements */
        .form-group {
            margin-bottom: 15px;
        }

        .form-label {
            display: block;
            font-size: 12px;
            color: #888;
            margin-bottom: 5px;
        }

        textarea, input[type="text"] {
            width: 100%;
            padding: 12px;
            background: #222;
            border: none;
            border-radius: 10px;
            color: white;
            font-size: 14px;
            font-family: inherit;
        }

        textarea {
            min-height: 150px;
            resize: vertical;
        }

        .btn {
            width: 100%;
            padding: 15px;
            border: none;
            border-radius: 10px;
            font-size: 14px;
            font-weight: bold;
            cursor: pointer;
            margin-bottom: 10px;
        }

        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }

        .btn-success {
            background: linear-gradient(135deg, #11998e 0%, #38ef7d 100%);
            color: white;
        }

        .btn-danger {
            background: linear-gradient(135deg, #ff416c 0%, #ff4b2b 100%);
            color: white;
        }

        .btn-secondary {
            background: #333;
            color: white;
        }

        .btn:active {
            transform: scale(0.98);
        }

        /* Info Box */
        .info-box {
            background: rgba(102, 126, 234, 0.1);
            border-left: 3px solid #667eea;
            padding: 15px;
            border-radius: 0 10px 10px 0;
            margin-bottom: 15px;
            font-size: 12px;
            color: #aaa;
        }

        /* Toast */
        .toast {
            position: fixed;
            top: 20px;
            left: 50%;
            transform: translateX(-50%) translateY(-100px);
            background: #38ef7d;
            color: #000;
            padding: 12px 25px;
            border-radius: 25px;
            font-weight: bold;
            transition: transform 0.3s ease;
            z-index: 300;
        }

        .toast.show {
            transform: translateX(-50%) translateY(0);
        }

        .toast.error {
            background: #ff416c;
            color: white;
        }

        /* Bottom Navigation */
        .bottom-nav {
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            background: #111;
            padding: 15px;
            display: flex;
            gap: 10px;
        }

        .nav-btn {
            flex: 1;
            padding: 12px;
            background: #222;
            border: none;
            border-radius: 10px;
            color: #888;
            font-size: 12px;
            cursor: pointer;
            text-align: center;
        }

        .nav-btn.active {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }

        /* Similar Names List */
        .similar-item {
            background: #1a1a1a;
            border-radius: 10px;
            padding: 10px;
            margin-bottom: 10px;
            font-size: 12px;
        }

        .similar-item .names {
            display: flex;
            justify-content: space-between;
            margin-bottom: 5px;
        }

        .similar-item .similarity {
            color: #ff416c;
            font-weight: bold;
        }
    </style>
</head>
<body>
    <?php
    require_once 'functions.php';

    $stats = getStats();
    $links = loadLinks('links.txt');
    $similar = findSimilarNames($links, 75);
    ?>

    <div class="header">
        <h1>Zarzadzanie</h1>
    </div>

    <!-- Stats -->
    <div class="stats-grid">
        <div class="stat-card pending">
            <div class="stat-value"><?= $stats['pending'] ?></div>
            <div class="stat-label">Do przejrzenia</div>
        </div>
        <div class="stat-card">
            <div class="stat-value"><?= $stats['total'] ?></div>
            <div class="stat-label">Wszystkich</div>
        </div>
        <div class="stat-card accepted">
            <div class="stat-value"><?= $stats['accepted'] ?></div>
            <div class="stat-label">Zaakceptowanych</div>
        </div>
        <div class="stat-card rejected">
            <div class="stat-value"><?= $stats['rejected'] ?></div>
            <div class="stat-label">Odrzuconych</div>
        </div>
    </div>

    <!-- Progress -->
    <div class="progress-container">
        <div class="progress-bar">
            <div class="progress-fill" style="width: <?= $stats['progress'] ?>%"></div>
        </div>
        <div class="progress-label">Postep: <?= $stats['progress'] ?>%</div>
    </div>

    <!-- Add Links Section -->
    <div class="section">
        <div class="section-title"><span>➕</span> Dodaj nowe linki</div>

        <div class="info-box">
            Wklej linki z Telegrama w formacie:<br>
            <code>Nazwa kanalu, [data]</code><br>
            <code>Nazwa</code><br>
            <code>https://mega.nz/...</code>
        </div>

        <form id="addLinksForm">
            <div class="form-group">
                <label class="form-label">Wklej tekst z Telegrama</label>
                <textarea id="newLinks" placeholder="Wklej tutaj tekst skopiowany z Telegrama..."></textarea>
            </div>
            <button type="submit" class="btn btn-primary">Dodaj linki</button>
        </form>
    </div>

    <!-- Quick Add Section -->
    <div class="section">
        <div class="section-title"><span>⚡</span> Szybkie dodawanie</div>

        <form id="quickAddForm">
            <div class="form-group">
                <label class="form-label">Nazwa</label>
                <input type="text" id="quickName" placeholder="np. Username">
            </div>
            <div class="form-group">
                <label class="form-label">URL</label>
                <input type="text" id="quickUrl" placeholder="https://mega.nz/folder/...">
            </div>
            <button type="submit" class="btn btn-success">Dodaj</button>
        </form>
    </div>

    <!-- Similar Names (potential duplicates) -->
    <?php if (!empty($similar)): ?>
    <div class="section">
        <div class="section-title"><span>⚠️</span> Potencjalne duplikaty (<?= count($similar) ?>)</div>

        <?php foreach (array_slice($similar, 0, 5) as $pair): ?>
        <div class="similar-item">
            <div class="names">
                <span><?= htmlspecialchars($pair['name1']) ?></span>
                <span class="similarity"><?= $pair['similarity'] ?>%</span>
                <span><?= htmlspecialchars($pair['name2']) ?></span>
            </div>
        </div>
        <?php endforeach; ?>

        <?php if (count($similar) > 5): ?>
        <p style="text-align: center; color: #666; font-size: 12px;">
            ...i <?= count($similar) - 5 ?> wiecej
        </p>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <!-- Bulk Reject Section -->
    <div class="section">
        <div class="section-title"><span>🗑️</span> Masowe odrzucanie</div>

        <div class="info-box" style="border-left-color: #ff416c;">
            Odrzuc wszystkie profile <strong>starsze niz</strong> wybrana data.<br>
            Zabezpieczenie: musisz wpisac PIN (dzien i miesiac wybranej daty w formacie DDMM).
        </div>

        <div class="form-group">
            <label class="form-label">Odrzuc profile starsze niz:</label>
            <input type="date" id="bulkRejectDate" style="width:100%; padding:12px; background:#222; border:none; border-radius:10px; color:white; font-size:14px;">
        </div>

        <button class="btn btn-secondary" onclick="previewBulkReject()">Podglad - ile zostanie odrzuconych?</button>

        <div id="bulkPreview" style="display:none; margin-top:15px; padding:15px; background:#1a1a1a; border-radius:10px;">
            <div style="font-size:24px; font-weight:bold; color:#ff416c; text-align:center;" id="previewCount">0</div>
            <div style="font-size:12px; color:#888; text-align:center; margin-bottom:10px;">profili do odrzucenia</div>
            <div id="previewSample" style="font-size:11px; color:#666;"></div>
        </div>

        <div id="bulkPinSection" style="display:none; margin-top:15px;">
            <div class="form-group">
                <label class="form-label">Wpisz PIN (DDMM wybranej daty) aby potwierdzic:</label>
                <input type="text" id="bulkPin" placeholder="np. 0511 dla 05.11" maxlength="4" style="text-align:center; font-size:20px; letter-spacing:5px;">
            </div>
            <button class="btn btn-danger" onclick="executeBulkReject()">Odrzuc wszystkie</button>
        </div>
    </div>

    <!-- Danger Zone -->
    <div class="section">
        <div class="section-title"><span>⚠️</span> Strefa niebezpieczna</div>

        <button class="btn btn-secondary" onclick="clearRejected()">Wyczysc odrzucone</button>
        <button class="btn btn-danger" onclick="resetAll()">Resetuj wszystko</button>
    </div>

    <!-- Bottom Navigation -->
    <div class="bottom-nav">
        <button class="nav-btn" onclick="window.location.href='index.php'">Przegladaj</button>
        <button class="nav-btn" onclick="window.location.href='accepted.php'">Zaakceptowane</button>
        <button class="nav-btn active">Zarzadzaj</button>
    </div>

    <div class="toast" id="toast"></div>

    <script>
        function showToast(message, isError = false) {
            const toast = document.getElementById('toast');
            toast.textContent = message;
            toast.className = 'toast show' + (isError ? ' error' : '');
            setTimeout(() => toast.classList.remove('show'), 2000);
        }

        // Add links form
        document.getElementById('addLinksForm').addEventListener('submit', async (e) => {
            e.preventDefault();
            const text = document.getElementById('newLinks').value.trim();
            if (!text) return;

            try {
                const response = await fetch('add_links.php', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                    body: 'text=' + encodeURIComponent(text)
                });

                const result = await response.json();
                if (result.success) {
                    showToast('Dodano ' + result.added + ' linkow!');
                    document.getElementById('newLinks').value = '';
                    setTimeout(() => location.reload(), 1500);
                } else {
                    showToast(result.error, true);
                }
            } catch (e) {
                showToast('Blad!', true);
            }
        });

        // Quick add form
        document.getElementById('quickAddForm').addEventListener('submit', async (e) => {
            e.preventDefault();
            const name = document.getElementById('quickName').value.trim();
            const url = document.getElementById('quickUrl').value.trim();
            if (!url) return;

            try {
                const response = await fetch('add_links.php', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                    body: 'name=' + encodeURIComponent(name) + '&url=' + encodeURIComponent(url)
                });

                const result = await response.json();
                if (result.success) {
                    showToast('Dodano link!');
                    document.getElementById('quickName').value = '';
                    document.getElementById('quickUrl').value = '';
                } else {
                    showToast(result.error, true);
                }
            } catch (e) {
                showToast('Blad!', true);
            }
        });

        async function clearRejected() {
            if (!confirm('Czy na pewno chcesz wyczyścić listę odrzuconych?')) return;

            try {
                const response = await fetch('api.php', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify({action: 'clear_rejected'})
                });

                const result = await response.json();
                if (result.success) {
                    showToast('Wyczyszczono!');
                    setTimeout(() => location.reload(), 1000);
                }
            } catch (e) {
                showToast('Blad!', true);
            }
        }

        async function resetAll() {
            if (!confirm('UWAGA! To usunie wszystkie zaakceptowane i odrzucone linki. Kontynuowac?')) return;
            if (!confirm('Czy jestes ABSOLUTNIE pewien?')) return;

            try {
                const response = await fetch('api.php', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify({action: 'reset_all'})
                });

                const result = await response.json();
                if (result.success) {
                    showToast('Zresetowano!');
                    setTimeout(() => location.reload(), 1000);
                }
            } catch (e) {
                showToast('Blad!', true);
            }
        }

        // === MASOWE ODRZUCANIE ===
        let bulkRejectDate = '';

        async function previewBulkReject() {
            const dateInput = document.getElementById('bulkRejectDate');
            bulkRejectDate = dateInput.value;

            if (!bulkRejectDate) {
                showToast('Wybierz date!', true);
                return;
            }

            try {
                const response = await fetch('api.php', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify({
                        action: 'bulk_reject_preview',
                        before_date: bulkRejectDate
                    })
                });

                const result = await response.json();

                if (result.success) {
                    document.getElementById('bulkPreview').style.display = 'block';
                    document.getElementById('previewCount').textContent = result.count;

                    // Pokaz przykladowe profile
                    let sampleHtml = '';
                    if (result.sample && result.sample.length > 0) {
                        sampleHtml = '<div style="margin-top:10px;"><strong>Przyklad:</strong><br>';
                        result.sample.forEach(item => {
                            sampleHtml += `<span style="color:#aaa;">${item.name}</span> <span style="color:#555;">(${item.date})</span><br>`;
                        });
                        if (result.count > 5) {
                            sampleHtml += `<span style="color:#555;">...i ${result.count - 5} wiecej</span>`;
                        }
                        sampleHtml += '</div>';
                    }
                    document.getElementById('previewSample').innerHTML = sampleHtml;

                    // Pokaz sekcje z PIN tylko jesli sa profile do odrzucenia
                    if (result.count > 0) {
                        document.getElementById('bulkPinSection').style.display = 'block';
                        document.getElementById('bulkPin').value = '';
                    } else {
                        document.getElementById('bulkPinSection').style.display = 'none';
                    }
                } else {
                    showToast(result.error || 'Blad', true);
                }
            } catch (e) {
                showToast('Blad polaczenia!', true);
            }
        }

        async function executeBulkReject() {
            const pin = document.getElementById('bulkPin').value;

            if (!pin || pin.length !== 4) {
                showToast('Wpisz 4-cyfrowy PIN!', true);
                return;
            }

            if (!confirm(`Czy na pewno chcesz odrzucic wszystkie profile starsze niz ${bulkRejectDate}?`)) {
                return;
            }

            try {
                const response = await fetch('api.php', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify({
                        action: 'bulk_reject',
                        before_date: bulkRejectDate,
                        pin: pin
                    })
                });

                const result = await response.json();

                if (result.success) {
                    showToast(`Odrzucono ${result.rejected_count} profili!`);
                    setTimeout(() => location.reload(), 1500);
                } else {
                    showToast(result.error || 'Nieprawidlowy PIN', true);
                }
            } catch (e) {
                showToast('Blad!', true);
            }
        }
    </script>
</body>
</html>
