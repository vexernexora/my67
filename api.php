<?php
// api.php - zawsze zwraca JSON
ini_set('display_errors', '0');
error_reporting(0);

header('Content-Type: application/json; charset=utf-8');

require_once 'functions.php';

// === HELPER FUNCTIONS (muszą być na początku) ===

function respond($ok, $error = '', $extra = []) {
    echo json_encode(array_merge(['success' => $ok, 'error' => $error], $extra), JSON_UNESCAPED_UNICODE);
    exit;
}

function respondData($arr) {
    echo json_encode($arr, JSON_UNESCAPED_UNICODE);
    exit;
}

function saveLastAction($url, $type) {
    $lastActionFile = __DIR__ . '/last_action.json';

    // Load existing stack (handle both old single-object and new array format)
    $stack = [];
    if (file_exists($lastActionFile)) {
        $data = json_decode(file_get_contents($lastActionFile), true);
        if (is_array($data)) {
            $stack = isset($data[0]) || empty($data) ? $data : [$data];
        }
    }

    // Push new action
    $stack[] = ['url' => $url, 'type' => $type, 'timestamp' => time()];

    // Keep last 100 actions
    if (count($stack) > 100) {
        $stack = array_slice($stack, -100);
    }

    file_put_contents(
        $lastActionFile,
        json_encode(array_values($stack), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        LOCK_EX
    );
}

function logDailyAction($type, $count = 1) {
    $statsFile = __DIR__ . '/daily_stats.json';
    $today = date('Y-m-d');

    $stats = [];
    if (file_exists($statsFile)) {
        $stats = json_decode(file_get_contents($statsFile), true) ?: [];
    }

    if (!isset($stats[$today])) {
        $stats[$today] = ['accepted' => 0, 'rejected' => 0, 'skipped' => 0, 'bulk_reject' => 0];
    }

    if ($type === 'accept') {
        $stats[$today]['accepted'] += $count;
    } elseif ($type === 'reject') {
        $stats[$today]['rejected'] += $count;
    } elseif ($type === 'skip') {
        $stats[$today]['skipped'] += $count;
    } elseif ($type === 'bulk_reject') {
        $stats[$today]['bulk_reject'] += $count;
        $stats[$today]['rejected'] += $count;
    }

    $stats = array_slice($stats, -30, 30, true);
    file_put_contents($statsFile, json_encode($stats, JSON_PRETTY_PRINT), LOCK_EX);
}

$raw = file_get_contents('php://input');
if (!$raw) respond(false, 'Brak danych');

$data = json_decode($raw, true);
if (!is_array($data)) respond(false, 'Zły JSON');

$action = $data['action'] ?? '';

// === UNDO - cofnij ostatnią akcję (stos historii) ===
if ($action === 'undo') {
    $lastActionFile = __DIR__ . '/last_action.json';

    $stack = [];
    if (file_exists($lastActionFile)) {
        $data = json_decode(file_get_contents($lastActionFile), true);
        if (is_array($data)) {
            $stack = isset($data[0]) || empty($data) ? $data : [$data];
        }
    }

    if (empty($stack)) {
        respond(false, 'Brak akcji do cofnięcia');
    }

    $lastAction = array_pop($stack);

    if (empty($lastAction['url']) || empty($lastAction['type'])) {
        respond(false, 'Uszkodzona historia');
    }

    $targetFile = __DIR__ . ($lastAction['type'] === 'accept' ? '/accepted.txt' : '/rejected.txt');

    if (file_exists($targetFile)) {
        $lines = file($targetFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $lines = array_values(array_filter($lines, fn($line) => trim($line) !== $lastAction['url']));
        file_put_contents($targetFile, implode("\n", $lines) . (count($lines) ? "\n" : ""), LOCK_EX);
    }

    if (empty($stack)) {
        @unlink($lastActionFile);
    } else {
        file_put_contents(
            $lastActionFile,
            json_encode(array_values($stack), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            LOCK_EX
        );
    }

    respond(true, '', ['undone' => $lastAction, 'remaining' => count($stack)]);
}

// === SKIP - pomiń na później ===
if ($action === 'skip') {
    $url = trim($data['url'] ?? '');
    if ($url === '') respond(false, 'Brak URL');

    $skipFile = __DIR__ . '/skipped.txt';

    // Dodaj do skipped z timestampem
    $skipEntry = $url . '|' . time() . "\n";
    file_put_contents($skipFile, $skipEntry, FILE_APPEND | LOCK_EX);

    // Zapisz jako ostatnia akcja
    saveLastAction($url, 'skip');
    logDailyAction('skip');

    respond(true);
}

// === PREVIEW masowego odrzucania - policz ile profili ===
if ($action === 'bulk_reject_preview') {
    $beforeDate = $data['before_date'] ?? '';
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $beforeDate)) {
        respond(false, 'Nieprawidłowa data');
    }

    $targetTimestamp = strtotime($beforeDate . ' 23:59:59');

    $links = loadLinks(__DIR__ . '/links.txt');
    $accepted = loadSimpleList(__DIR__ . '/accepted.txt');
    $rejected = loadSimpleList(__DIR__ . '/rejected.txt');
    $pending = getPendingLinks($links, $accepted, $rejected);

    $count = 0;
    $sample = [];
    foreach ($pending as $link) {
        if (($link['timestamp'] ?? 0) > 0 && $link['timestamp'] <= $targetTimestamp) {
            $count++;
            if (count($sample) < 5) {
                $sample[] = [
                    'name' => $link['name'] ?? 'Unknown',
                    'date' => $link['date'] ?? ''
                ];
            }
        }
    }

    respondData([
        'success' => true,
        'count' => $count,
        'sample' => $sample,
        'date_formatted' => date('d.m.Y', $targetTimestamp)
    ]);
}

// === MASOWE ODRZUCANIE z PIN ===
if ($action === 'bulk_reject') {
    $beforeDate = $data['before_date'] ?? '';
    $pin = $data['pin'] ?? '';

    // PIN musi być 4-cyfrowy i równy dacie w formacie DDMM
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $beforeDate)) {
        respond(false, 'Nieprawidłowa data');
    }

    $targetTimestamp = strtotime($beforeDate . ' 23:59:59');
    $expectedPin = date('dm', $targetTimestamp); // np. "0511" dla 05.11

    if ($pin !== $expectedPin) {
        respond(false, 'Nieprawidłowy PIN. Wpisz dzień i miesiąc wybranej daty (DDMM)');
    }

    $links = loadLinks(__DIR__ . '/links.txt');
    $accepted = loadSimpleList(__DIR__ . '/accepted.txt');
    $rejected = loadSimpleList(__DIR__ . '/rejected.txt');
    $pending = getPendingLinks($links, $accepted, $rejected);

    $toReject = [];
    foreach ($pending as $link) {
        if (($link['timestamp'] ?? 0) > 0 && $link['timestamp'] <= $targetTimestamp) {
            $toReject[] = $link['url'];
        }
    }

    if (empty($toReject)) {
        respond(false, 'Brak profili do odrzucenia');
    }

    // Zapisz do rejected.txt
    $rejectedFile = __DIR__ . '/rejected.txt';
    file_put_contents($rejectedFile, implode("\n", $toReject) . "\n", FILE_APPEND | LOCK_EX);

    // Zaloguj
    logDailyAction('bulk_reject', count($toReject));

    respond(true, '', ['rejected_count' => count($toReject)]);
}

// === SEARCH - wyszukiwarka w pending ===
if ($action === 'search') {
    $query = trim($data['query'] ?? '');
    if (strlen($query) < 2) {
        respond(false, 'Wpisz minimum 2 znaki');
    }

    $links = loadLinks(__DIR__ . '/links.txt');
    $accepted = loadSimpleList(__DIR__ . '/accepted.txt');
    $rejected = loadSimpleList(__DIR__ . '/rejected.txt');
    $pending = getPendingLinks($links, $accepted, $rejected);

    $queryLower = mb_strtolower($query);
    $results = [];

    foreach ($pending as $key => $link) {
        $nameLower = mb_strtolower($link['name'] ?? '');
        $channelLower = mb_strtolower($link['channel'] ?? '');

        if (strpos($nameLower, $queryLower) !== false || strpos($channelLower, $queryLower) !== false) {
            $results[] = [
                'key' => $key,
                'name' => $link['name'] ?? 'Unknown',
                'channel' => $link['channel'] ?? '',
                'date' => $link['date'] ?? '',
                'url' => $link['url']
            ];

            if (count($results) >= 20) break; // Limit wyników
        }
    }

    respondData([
        'success' => true,
        'results' => $results,
        'total' => count($results)
    ]);
}

// === GET STATS - statystyki dzienne ===
if ($action === 'get_daily_stats') {
    $statsFile = __DIR__ . '/daily_stats.json';
    $today = date('Y-m-d');

    $stats = [];
    if (file_exists($statsFile)) {
        $stats = json_decode(file_get_contents($statsFile), true) ?: [];
    }

    $todayStats = $stats[$today] ?? ['accepted' => 0, 'rejected' => 0, 'skipped' => 0];

    respondData([
        'success' => true,
        'today' => $todayStats,
        'date' => $today
    ]);
}

// === Standardowe akcje accept/reject ===
$url = trim($data['url'] ?? '');

if (!in_array($action, ['accept','reject', 'clear_rejected', 'reset_all'], true)) respond(false, 'Zła akcja');

// Obsługa clear_rejected
if ($action === 'clear_rejected') {
    file_put_contents(__DIR__ . '/rejected.txt', '', LOCK_EX);
    respond(true);
}

// Obsługa reset_all
if ($action === 'reset_all') {
    file_put_contents(__DIR__ . '/accepted.txt', '', LOCK_EX);
    file_put_contents(__DIR__ . '/rejected.txt', '', LOCK_EX);
    @unlink(__DIR__ . '/last_action.json');
    @unlink(__DIR__ . '/last_action.txt');
    @unlink(__DIR__ . '/skipped.txt');
    respond(true);
}

if ($url === '' || stripos($url, 'http') !== 0) respond(false, 'Zły URL');

$file = __DIR__ . (($action === 'accept') ? '/accepted.txt' : '/rejected.txt');

if (!file_exists($file)) @file_put_contents($file, "");

$existing = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
$existing = array_map('trim', $existing);

if (!in_array($url, $existing, true)) {
    $ok = file_put_contents($file, $url . "\n", FILE_APPEND | LOCK_EX);
    if ($ok === false) respond(false, 'Brak uprawnień do zapisu ' . basename($file));
}

// Zapisz jako ostatnia akcja (do UNDO)
saveLastAction($url, $action);

// Loguj dzienną statystykę
logDailyAction($action);

respond(true);