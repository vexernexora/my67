<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Link Browser</title>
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
        .stat-value{
            font-weight:bold;
            font-size:14px;
        }
        .stat-label{
            color:#666;
            font-size:9px;
        }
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
        .card.slide-out-left{
            animation:slideOutLeft .3s ease forwards;
        }
        .card.slide-out-right{
            animation:slideOutRight .3s ease forwards;
        }
        @keyframes slideOutLeft{
            to{ opacity:0; transform:translateX(-150%) rotate(-10deg); }
        }
        @keyframes slideOutRight{
            to{ opacity:0; transform:translateX(150%) rotate(10deg); }
        }
        @keyframes slideIn{
            from{opacity:0; transform:translateY(20px) scale(0.95);}
            to{opacity:1; transform:translateY(0) scale(1);}
        }
        .card.is-new{
            box-shadow:0 10px 40px rgba(56,239,125,0.2), 0 0 0 2px rgba(56,239,125,0.3);
        }
        .card.is-new::before{
            content:'NOWY';
            position:absolute;
            top:10px;
            right:10px;
            background:linear-gradient(135deg,#11998e 0%,#38ef7d 100%);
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
            background:linear-gradient(135deg,#667eea 0%,#764ba2 100%);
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
        .card-date{
            font-size:10px;
            color:#555;
        }
        .empty-state{
            text-align:center;
            color:#555;
        }
        .empty-state h2{
            font-size:20px;
            margin-bottom:10px;
            color:#444;
        }
        .action-bar{
            background:#111;
            padding:15px;
            padding-bottom:max(15px, env(safe-area-inset-bottom));
            flex-shrink:0;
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
        .btn:active{
            transform:scale(.95);
            opacity:0.8;
        }
        .btn:disabled{
            opacity:.3;
        }
        .btn-reject{
            background:linear-gradient(135deg,#ff416c 0%,#ff4b2b 100%);
            color:#fff;
        }
        .btn-accept{
            background:linear-gradient(135deg,#11998e 0%,#38ef7d 100%);
            color:#fff;
        }
        .btn-open{
            background:linear-gradient(135deg,#667eea 0%,#764ba2 100%);
            color:#fff;
        }
        .btn-icon{
            font-size:22px;
        }
        .quick-actions{
            display:flex;
            gap:8px;
            justify-content:center;
        }
        .quick-btn{
            padding:8px 12px;
            background:rgba(255,255,255,0.08);
            border:none;
            border-radius:15px;
            color:#666;
            font-size:11px;
            cursor:pointer;
        }
        .quick-btn:active{
            background:rgba(255,255,255,0.15);
        }
        .undo-link{
            text-align:center;
            margin-bottom:10px;
        }
        .undo-link a{
            color:#555;
            font-size:11px;
            text-decoration:none;
            padding:5px 10px;
        }
        .undo-link a:active{
            color:#fff;
        }
        .undo-link.hidden{
            display:none;
        }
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
        .toast.show{
            transform:translateX(-50%) translateY(0);
        }
        .toast.success{
            background:linear-gradient(135deg,#11998e 0%,#38ef7d 100%);
            color:#fff;
        }
        .toast.error{
            background:linear-gradient(135deg,#ff416c 0%,#ff4b2b 100%);
            color:#fff;
        }
    </style>
</head>
<body>

<?php
require_once 'functions.php';

$links = loadLinks(__DIR__ . '/links.txt');
$accepted = loadSimpleList(__DIR__ . '/accepted.txt');
$rejected = loadSimpleList(__DIR__ . '/rejected.txt');
$pending = getPendingLinks($links, $accepted, $rejected);
$current = !empty($pending) ? reset($pending) : null;
$currentKey = !empty($pending) ? key($pending) : null;

$stats = [
    'total' => count($links),
    'pending' => count($pending),
    'accepted' => count($accepted),
    'rejected' => count($rejected)
];

function firstChar($s) {
    $s = (string)$s;
    if ($s === '') return '?';
    return function_exists('mb_substr') ? mb_substr($s, 0, 1) : substr($s, 0, 1);
}

function isCurrentMonth($dateStr) {
    if (empty($dateStr)) return false;
    $parts = explode(' ', $dateStr);
    if (count($parts) < 1) return false;
    $dateParts = explode('.', $parts[0]);
    if (count($dateParts) !== 3) return false;
    $month = (int)$dateParts[1];
    $year = (int)$dateParts[2];
    return ($year === (int)date('Y') && $month === (int)date('m'));
}

$isNew = $current && isCurrentMonth($current['date'] ?? '');

// Undo stack count
$undoCount = 0;
$undoFile = __DIR__ . '/last_action.json';
if (file_exists($undoFile)) {
    $undoData = json_decode(file_get_contents($undoFile), true);
    if (is_array($undoData)) {
        $undoCount = isset($undoData[0]) || empty($undoData) ? count($undoData) : 1;
    }
}

$imageToShow = '';
if ($current && !empty($current['image'])) {
    $imgPath = $current['image'];
    if (preg_match('/^https?:\/\//i', $imgPath)) {
        $imageToShow = $imgPath;
    } else {
        $imgPath = ltrim($imgPath, '/');
        $fullPath = __DIR__ . '/' . $imgPath;
        if (file_exists($fullPath)) {
            $imageToShow = '/' . $imgPath;
        }
    }
}
?>

    <div class="stats-bar">
        <div class="stat">
            <div class="stat-value"><?= $stats['pending'] ?></div>
            <div class="stat-label">Oczekuje</div>
        </div>
        <div class="stat">
            <div class="stat-value" style="color:#38ef7d;"><?= $stats['accepted'] ?></div>
            <div class="stat-label">Tak</div>
        </div>
        <div class="stat">
            <div class="stat-value" style="color:#ff416c;"><?= $stats['rejected'] ?></div>
            <div class="stat-label">Nie</div>
        </div>
        <div class="stat">
            <div class="stat-value"><?= $stats['total'] ?></div>
            <div class="stat-label">Razem</div>
        </div>
    </div>

    <div class="content">
        <?php if ($current): ?>
        <div class="card <?= $isNew ? 'is-new' : '' ?>" id="currentCard">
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
                Zaakceptowane: <?= $stats['accepted'] ?><br>
                Odrzucone: <?= $stats['rejected'] ?>
            </p>
        </div>
        <?php endif; ?>
    </div>

    <div class="action-bar">
        <div class="action-buttons">
            <button class="btn btn-reject" onclick="action('reject')" <?= !$current ? 'disabled' : '' ?>>
                <span class="btn-icon">✕</span><span>Nie</span>
            </button>
            <button class="btn btn-open" onclick="action('open')" <?= !$current ? 'disabled' : '' ?>>
                <span class="btn-icon">↗</span><span>Otworz</span>
            </button>
            <button class="btn btn-accept" onclick="action('accept')" <?= !$current ? 'disabled' : '' ?>>
                <span class="btn-icon">✓</span><span>Tak</span>
            </button>
        </div>
        <div class="undo-link <?= $undoCount === 0 ? 'hidden' : '' ?>" id="undoLink">
            <a href="#" onclick="undoLast(); return false;">↩ Cofnij<?= $undoCount > 1 ? " ($undoCount)" : "" ?></a>
        </div>
        <div class="quick-actions">
            <button class="quick-btn" onclick="window.location.href='accepted.php'">Zaakceptowane</button>
            <button class="quick-btn" onclick="window.location.href='rejected.php'">Odrzucone</button>
            <button class="quick-btn" onclick="window.location.href='search.php'">Wyszukiwarka</button>
            <button class="quick-btn" onclick="window.location.href='second_chance.php'">♻ Druga szansa</button>
            <button class="quick-btn" onclick="window.location.href='manage.php'">Zarzadzaj</button>
        </div>
    </div>

    <div class="toast" id="toast"></div>

    <script>
        let currentUrl = <?= $current ? json_encode($current['url']) : 'null' ?>;
        let currentKey = <?= $currentKey !== null ? json_encode($currentKey) : 'null' ?>;

        function showToast(message, type = '') {
            const toast = document.getElementById('toast');
            toast.textContent = message;
            toast.className = 'toast show ' + type;
            setTimeout(() => toast.classList.remove('show'), 1500);
        }

        async function action(type) {
            if (!currentKey || !currentUrl) return;

            if (type === 'open') {
                window.open(currentUrl, '_blank');
                return;
            }

            const card = document.getElementById('currentCard');
            if (card) {
                card.classList.add(type === 'accept' ? 'slide-out-right' : 'slide-out-left');
            }

            try {
                const response = await fetch('api.php', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify({
                        action: type,
                        key: currentKey,
                        url: currentUrl
                    })
                });
                const result = await response.json();

                if (result.success) {
                    showToast(type === 'accept' ? '✓' : '✕', type === 'accept' ? 'success' : 'error');
                    setTimeout(() => window.location.reload(), 200);
                } else {
                    showToast('Blad: ' + (result.error || ''), 'error');
                    if (card) card.classList.remove('slide-out-left', 'slide-out-right');
                }
            } catch (e) {
                showToast('Blad!', 'error');
                if (card) card.classList.remove('slide-out-left', 'slide-out-right');
            }
        }

        // Cofnij ostatni (stos historii)
        async function undoLast() {
            try {
                const response = await fetch('api.php', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify({ action: 'undo' })
                });
                const result = await response.json();
                if (result.success) {
                    showToast('↩ Cofnieto', 'success');
                    setTimeout(() => window.location.reload(), 300);
                } else {
                    showToast(result.error || 'Nie mozna cofnac', 'error');
                    document.getElementById('undoLink').classList.add('hidden');
                }
            } catch (e) {
                showToast('Blad', 'error');
            }
        }

        // Klawiatura
        document.addEventListener('keydown', (e) => {
            const key = e.key.toLowerCase();
            if (key === 'a') action('accept');
            else if (key === 'r') action('reject');
            else if (key === 'o') action('open');
            else if (key === 'z') undoLast();
        });

        // Swipe na mobile
        let touchStartX = 0;
        let touchStartY = 0;
        document.addEventListener('touchstart', e => {
            touchStartX = e.touches[0].clientX;
            touchStartY = e.touches[0].clientY;
        });
        document.addEventListener('touchend', e => {
            const diffX = touchStartX - e.changedTouches[0].clientX;
            const diffY = touchStartY - e.changedTouches[0].clientY;

            if (Math.abs(diffY) < 50) {
                if (diffX > 80) action('reject');
                else if (diffX < -80) action('accept');
            }
            if (diffY > 80 && Math.abs(diffX) < 50) action('open');
        });
    </script>
</body>
</html>
