<?php
session_start();
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/second_chance_store.php';
header('Content-Type: text/html; charset=utf-8');

if (isset($_GET['reset'])) {
    sc_reset_state();
    $_SESSION['sc_history'] = [];
    header('Location: second_chance.php');
    exit;
}

// Load persistent progress (file-based state + migration if needed)
$state = sc_load_state(__DIR__ . '/accepted.txt');
$progress = [
    'reviewed' => $state['reviewed'],
    'restored' => $state['restored'],
];

$links = loadLinks(__DIR__ . '/links.txt');

// Load rejected in FILE ORDER (oldest rejection = top of file = first)
$rejectedFile = __DIR__ . '/rejected.txt';
$rejectedOrdered = [];
if (file_exists($rejectedFile)) {
    $rejectedOrdered = array_values(array_filter(
        array_map('trim', file($rejectedFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES))
    ));
}

// Build URL â€ş link lookup
$linksByUrl = [];
foreach ($links as $link) {
    $u = trim($link['url'] ?? '');
    if ($u !== '') {
        $linksByUrl[$u] = $link;
    }
}

// Reviewed to set for O(1) lookup (tracked by URL)
$reviewedSet   = array_flip($progress['reviewed']);
$current       = null;
$currentUrl    = null; // URL aktualnej karty (= klucz Ĺ›ledzenia)
$totalRejected = 0;

// Iteruj rejected.txt w kolejnoĹ›ci (najstarsze pierwsze)
foreach ($rejectedOrdered as $rejUrl) {
    if (!isset($linksByUrl[$rejUrl])) continue;
    $totalRejected++;
    if ($current === null && !isset($reviewedSet[$rejUrl])) {
        $current    = $linksByUrl[$rejUrl];
        $currentUrl = $rejUrl; // URL = klucz Ĺ›ledzenia
    }
}

$doneThisRound = count($progress['reviewed']);
$restoredCount = count($progress['restored']);
$progressPct   = $totalRejected > 0 ? round($doneThisRound / $totalRejected * 100) : 100;
$undoCount     = count($state['undo']);

function firstChar($s) {
    $s = (string)$s;
    if ($s === '') return '?';
    return function_exists('mb_substr') ? mb_substr($s, 0, 1) : substr($s, 0, 1);
}

$imageToShow = '';
if ($current && !empty($current['image'])) {
    $imgPath = $current['image'];
    if (preg_match('/^https?:\/\//i', $imgPath)) {
        $imageToShow = $imgPath;
    } else {
        $imgPath  = ltrim($imgPath, '/');
        $fullPath = __DIR__ . '/' . $imgPath;
        if (file_exists($fullPath)) {
            $imageToShow = '/' . $imgPath;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Druga Szansa – Link Browser</title>
    <style>
        * {
            margin:0;
            padding:0;
            box-sizing:border-box;
            -webkit-tap-highlight-color:transparent;
        }
        body{
            font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;
            background:#000;
            color:#fff;
            height:100dvh;
            min-height:100dvh;
            overflow:hidden;
            display:flex;
            flex-direction:column;
        }
        .stats-bar{
            background:#111;
            padding:12px 15px;
            display:flex;
            justify-content:space-between;
            font-size:11px;
            flex-shrink:0;
        }
        .stat{
            text-align:center;
            padding:5px 8px;
            background:rgba(255,255,255,0.05);
            border-radius:10px;
        }
        .stat-value{ font-weight:bold; font-size:14px; }
        .stat-label{ color:#666; font-size:9px; }
        .content{
            flex:1;
            display:flex;
            flex-direction:column;
            justify-content:center;
            align-items:center;
            padding:15px;
            overflow:hidden;
        }
        .card{
            position:relative;
            background:linear-gradient(145deg,#1a1a1a 0%,#0d0d0d 100%);
            border-radius:20px;
            padding:20px;
            max-width:350px;
            width:100%;
            box-shadow:0 10px 40px rgba(0,0,0,0.5);
            animation:slideIn .25s ease;
        }
        .card.slide-out-left{ animation:slideOutLeft .3s ease forwards; }
        .card.slide-out-right{ animation:slideOutRight .3s ease forwards; }
        @keyframes slideOutLeft{ to{ opacity:0; transform:translateX(-150%) rotate(-10deg); } }
        @keyframes slideOutRight{ to{ opacity:0; transform:translateX(150%) rotate(10deg); } }
        @keyframes slideIn{
            from{opacity:0; transform:translateY(20px) scale(0.95);}
            to{opacity:1; transform:translateY(0) scale(1);}
        }
        .card::before{
            content:'? DRUGA SZANSA';
            position:absolute;
            top:10px;
            right:10px;
            background:linear-gradient(135deg,#a855f7 0%,#ec4899 100%);
            color:#fff;
            padding:4px 10px;
            border-radius:10px;
            font-size:9px;
            font-weight:bold;
        }
        .card-name{
            font-size:22px;
            font-weight:bold;
            margin-bottom:12px;
            color:#fff;
            padding-right:120px;
        }
        .card-image{
            width:100%;
            max-height:250px;
            object-fit:cover;
            border-radius:12px;
            margin-bottom:12px;
            background:#222;
        }
        .card-image-placeholder{
            width:100%;
            height:180px;
            background:linear-gradient(135deg,#a855f7 0%,#ec4899 100%);
            border-radius:12px;
            margin-bottom:12px;
            display:flex;
            align-items:center;
            justify-content:center;
            font-size:50px;
        }
        .card-link{
            font-size:11px;
            color:#00d4ff;
            word-break:break-all;
            padding:10px;
            background:rgba(0,212,255,0.1);
            border-radius:10px;
            margin-bottom:8px;
        }
        .card-date{ font-size:10px; color:#555; }
        .empty-state{ text-align:center; color:#555; }
        .empty-state h2{ font-size:20px; margin-bottom:10px; color:#444; }
        .action-bar{
            background:#111;
            padding:15px;
            padding-bottom:max(15px, env(safe-area-inset-bottom));
            flex-shrink:0;
        }
        .progress-wrap{ margin-bottom:12px; }
        .progress-label{
            display:flex;
            justify-content:space-between;
            font-size:10px;
            color:#555;
            margin-bottom:5px;
        }
        .progress-bar{
            height:3px;
            background:rgba(255,255,255,0.08);
            border-radius:10px;
            overflow:hidden;
        }
        .progress-fill{
            height:100%;
            border-radius:10px;
            background:linear-gradient(90deg,#a855f7,#ec4899);
            transition:width 0.4s ease;
        }
        .action-buttons{
            display:flex;
            gap:10px;
            justify-content:center;
            margin-bottom:12px;
        }
        .btn{
            flex:1;
            max-width:100px;
            padding:14px 8px;
            border:none;
            border-radius:14px;
            font-size:12px;
            font-weight:bold;
            cursor:pointer;
            display:flex;
            flex-direction:column;
            align-items:center;
            gap:4px;
        }
        .btn:active{ transform:scale(.95); opacity:0.8; }
        .btn:disabled{ opacity:.3; }
        .btn-reject{ background:linear-gradient(135deg,#ff416c 0%,#ff4b2b 100%); color:#fff; }
        .btn-restore{ background:linear-gradient(135deg,#a855f7 0%,#ec4899 100%); color:#fff; }
        .btn-open{ background:linear-gradient(135deg,#667eea 0%,#764ba2 100%); color:#fff; }
        .btn-icon{ font-size:22px; }
        .quick-actions{ display:flex; gap:8px; justify-content:center; flex-wrap:wrap; }
        .quick-btn{
            padding:8px 12px;
            background:rgba(255,255,255,0.08);
            border:none;
            border-radius:15px;
            color:#666;
            font-size:11px;
            cursor:pointer;
        }
        .quick-btn:active{ background:rgba(255,255,255,0.15); }
        .undo-link{ text-align:center; margin-bottom:10px; }
        .undo-link a{ color:#555; font-size:11px; text-decoration:none; padding:5px 10px; }
        .undo-link a:active{ color:#fff; }
        .undo-link.hidden{ display:none; }
        .toast{
            position:fixed;
            top:70px;
            left:50%;
            transform:translateX(-50%) translateY(-100px);
            background:rgba(255,255,255,0.95);
            color:#000;
            padding:10px 20px;
            border-radius:20px;
            font-weight:bold;
            font-size:14px;
            transition:transform .3s ease;
            z-index:500;
        }
        .toast.show{ transform:translateX(-50%) translateY(0); }
        .toast.success{ background:linear-gradient(135deg,#a855f7 0%,#ec4899 100%); color:#fff; }
        .toast.error{ background:linear-gradient(135deg,#ff416c 0%,#ff4b2b 100%); color:#fff; }
    </style>
</head>
<body>

    <div class="stats-bar">
        <div class="stat">
            <div class="stat-value"><?= $totalRejected - $doneThisRound ?></div>
            <div class="stat-label">Zostało</div>
        </div>
        <div class="stat">
            <div class="stat-value" style="color:#ec4899;"><?= $restoredCount ?></div>
            <div class="stat-label">Przywrócono</div>
        </div>
        <div class="stat">
            <div class="stat-value" style="color:#ff416c;"><?= $totalRejected - $restoredCount ?></div>
            <div class="stat-label">Odrzucone</div>
        </div>
        <div class="stat">
            <div class="stat-value"><?= $totalRejected ?></div>
            <div class="stat-label">Razem</div>
        </div>
    </div>

    <div class="content">
        <?php if ($current): ?>
        <div class="card" id="currentCard">
            <div class="card-name"><?= htmlspecialchars($current['name'] ?? 'Unknown') ?></div>

            <?php if ($imageToShow): ?>
            <img src="<?= htmlspecialchars($imageToShow) ?>"
                 alt="Preview"
                 class="card-image"
                 loading="lazy"
                 onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
            <div class="card-image-placeholder" style="display:none;">
                <?= htmlspecialchars(firstChar($current['name'] ?? 'U')) ?>
            </div>
            <?php else: ?>
            <div class="card-image-placeholder">
                <?= htmlspecialchars(firstChar($current['name'] ?? 'U')) ?>
            </div>
            <?php endif; ?>

            <div class="card-link"><?= htmlspecialchars($current['url']) ?></div>
            <?php if (!empty($current['date'])): ?>
            <div class="card-date"><?= htmlspecialchars($current['date']) ?></div>
            <?php endif; ?>
        </div>

        <?php else: ?>
        <div class="empty-state">
            <h2>Wszystko przejrzane!</h2>
            <p>Brak linkow do przejrzenia.</p>
            <p style="margin-top:15px; font-size:12px;">
                Przywrócone: <?= $restoredCount ?><br>
                Pozostało odrzuconych: <?= $totalRejected - $restoredCount ?>
            </p>
            <p style="margin-top:12px;">
                <a href="second_chance.php?reset=1" style="color:#a855f7; font-size:12px; text-decoration:none;">
                    Zacznij od nowa
                </a>
            </p>
        </div>
        <?php endif; ?>
    </div>

    <div class="action-bar">
        <div class="progress-wrap">
            <div class="progress-label">
                <span>Postęp (zapisany)</span>
                <span><?= $doneThisRound ?>/<?= $totalRejected ?> — <?= $progressPct ?>%</span>
            </div>
            <div class="progress-bar">
                <div class="progress-fill" style="width:<?= $progressPct ?>%"></div>
            </div>
        </div>

        <!-- Zostaw (lewo) | Otwórz (środek) | Przywróć (prawo) -->
        <div class="action-buttons">
            <button class="btn btn-reject" onclick="scAction('keep_rejected')" <?= !$current ? 'disabled' : '' ?>>
                <span class="btn-icon">✕</span><span>Zostaw</span>
            </button>
            <button class="btn btn-open" onclick="scAction('open')" <?= !$current ? 'disabled' : '' ?>>
                <span class="btn-icon">↗</span><span>Otwórz</span>
            </button>
            <button class="btn btn-restore" onclick="scAction('restore')" <?= !$current ? 'disabled' : '' ?>>
                <span class="btn-icon">✓</span><span>Przywróć</span>
            </button>
        </div>

        <div class="undo-link <?= $undoCount === 0 ? 'hidden' : '' ?>" id="undoLink">
            <a href="#" onclick="scUndo(); return false;">↺ Cofnij<?= $undoCount > 1 ? " ($undoCount)" : "" ?></a>
        </div>

        <div class="quick-actions">
            <button class="quick-btn" onclick="window.location.href='index.php'">Powrót</button>
            <button class="quick-btn" onclick="window.location.href='accepted.php'">Zaakceptowane</button>
            <button class="quick-btn" onclick="window.location.href='rejected.php'">Odrzucone</button>
            <button class="quick-btn" onclick="window.location.href='second_chance.php?reset=1'">Reset postępu</button>
        </div>
    </div>

    <div class="toast" id="toast"></div>

    <script>
        // URL = klucz Ĺ›ledzenia (jedno i to samo)
        const currentUrl = <?= $currentUrl !== null ? json_encode($currentUrl) : 'null' ?>;

        function showToast(message, type = '') {
            const toast = document.getElementById('toast');
            toast.textContent = message;
            toast.className = 'toast show ' + type;
            setTimeout(() => toast.classList.remove('show'), 1500);
        }

        async function scAction(type) {
            if (!currentUrl) return;
            if (type === 'open') { window.open(currentUrl, '_blank'); return; }

            const card = document.getElementById('currentCard');
            if (card) card.classList.add(type === 'restore' ? 'slide-out-right' : 'slide-out-left');

            try {
                const response = await fetch('second_chance_api.php', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify({ action: type, key: currentUrl, url: currentUrl })
                });
                const result = await response.json();
                if (result.success) {
                    showToast(type === 'restore' ? 'Przywrócono!' : 'Zostaje odrzucony', type === 'restore' ? 'success' : 'error');
                    setTimeout(() => window.location.reload(), 200);
                } else {
                showToast('Błąd: ' + (result.error || ''), 'error');
                    if (card) card.classList.remove('slide-out-left', 'slide-out-right');
                }
            } catch (e) {
                showToast('Błąd!', 'error');
                if (card) card.classList.remove('slide-out-left', 'slide-out-right');
            }
        }

        async function scUndo() {
            try {
                const response = await fetch('second_chance_api.php', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify({ action: 'undo' })
                });
                const result = await response.json();
                if (result.success) {
                    showToast('Cofnięto', 'success');
                    setTimeout(() => window.location.reload(), 300);
                } else {
                showToast(result.error || 'Nie można cofnąć', 'error');
                    document.getElementById('undoLink').classList.add('hidden');
                }
            } catch (e) {
                showToast('Błąd', 'error');
            }
        }

        // Klawiatura: R = zostaw, A = przywróć, O = otwórz, Z = cofnij
        document.addEventListener('keydown', (e) => {
            const key = e.key.toLowerCase();
            if (key === 'r') scAction('keep_rejected');
            else if (key === 'a') scAction('restore');
            else if (key === 'o') scAction('open');
            else if (key === 'z') scUndo();
        });

        // Swipe: w lewo = zostaw, w prawo = przywróć
        let touchStartX = 0, touchStartY = 0;
        document.addEventListener('touchstart', e => {
            touchStartX = e.touches[0].clientX;
            touchStartY = e.touches[0].clientY;
        });
        document.addEventListener('touchend', e => {
            const diffX = touchStartX - e.changedTouches[0].clientX;
            const diffY = touchStartY - e.changedTouches[0].clientY;
            if (Math.abs(diffY) < 50) {
                if (diffX > 80)  scAction('keep_rejected');
                else if (diffX < -80) scAction('restore');
            }
            if (diffY > 80 && Math.abs(diffX) < 50) scAction('open');
        });
    </script>
</body>
</html>
