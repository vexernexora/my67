<?php
/**
 * second_chance_api.php
 * Postep sledzony po URL (nie md5).
 * Zapis do plikow txt (bez trzymania w RAM).
 */

ini_set('display_errors', '0');
error_reporting(0);

session_start();
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/second_chance_store.php';

header('Content-Type: application/json; charset=utf-8');

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input) || empty($input['action'])) {
    echo json_encode(['success' => false, 'error' => 'Brak akcji']);
    exit;
}

$action       = $input['action'];
$url          = trim($input['url'] ?? '');
$key          = $input['key'] ?? $url; // key = URL (dla kompatybilnosci)

$acceptedFile = __DIR__ . '/accepted.txt';
$rejectedFile = __DIR__ . '/rejected.txt';

function loadFileList(string $file): array {
    if (!file_exists($file)) return [];
    return array_values(array_filter(
        array_map('trim', file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES))
    ));
}

function saveFileList(string $file, array $items): bool {
    return file_put_contents($file, implode("\n", $items) . (count($items) ? "\n" : ''), LOCK_EX) !== false;
}

// --- UNDO ---
if ($action === 'undo') {
    $lock = sc_open_lock(true);
    $state = sc_load_state_unlocked($acceptedFile);

    if (empty($state['undo'])) {
        sc_close_lock($lock);
        echo json_encode(['success' => false, 'error' => 'Brak historii do cofniecia']);
        exit;
    }

    $last = array_pop($state['undo']);
    $prevAction = $last['action'] ?? '';
    $prevUrl = $last['url'] ?? '';

    if ($prevUrl !== '') {
        $state['reviewed'] = array_values(array_filter($state['reviewed'], fn($u) => $u !== $prevUrl));

        if ($prevAction === 'restore') {
            $state['restored'] = array_values(array_filter($state['restored'], fn($u) => $u !== $prevUrl));

            // Remove from accepted.txt
            $accepted = loadFileList($acceptedFile);
            $accepted = array_values(array_filter($accepted, fn($u) => $u !== $prevUrl));
            saveFileList($acceptedFile, $accepted);

            // Re-add to rejected.txt (at end = newest)
            $rejected = loadFileList($rejectedFile);
            if (!in_array($prevUrl, $rejected, true)) {
                $rejected[] = $prevUrl;
                saveFileList($rejectedFile, $rejected);
            }
        }
    }

    $saved = sc_save_state_unlocked($state);
    sc_append_log_unlocked(['action' => 'undo', 'url' => $prevUrl, 'prev_action' => $prevAction]);
    sc_close_lock($lock);

    echo json_encode(['success' => true, 'remaining' => count($state['undo']), 'saved_to_file' => $saved]);
    exit;
}

// --- Validate URL ---
if (empty($url)) {
    echo json_encode(['success' => false, 'error' => 'Brak URL']);
    exit;
}

// --- RESTORE ---
if ($action === 'restore') {
    $lock = sc_open_lock(true);

    // Remove from rejected.txt
    $rejected = loadFileList($rejectedFile);
    $rejected = array_values(array_filter($rejected, fn($u) => $u !== $url));
    saveFileList($rejectedFile, $rejected);

    // Add to accepted.txt
    $accepted = loadFileList($acceptedFile);
    if (!in_array($url, $accepted, true)) {
        $accepted[] = $url;
        saveFileList($acceptedFile, $accepted);
    }

    // Update progress
    $state = sc_load_state_unlocked($acceptedFile);
    if (!in_array($url, $state['reviewed'], true)) $state['reviewed'][] = $url;
    if (!in_array($url, $state['restored'], true)) $state['restored'][] = $url;
    $state['undo'][] = ['action' => 'restore', 'url' => $url, 'ts' => time()];
    $saved = sc_save_state_unlocked($state);
    sc_append_log_unlocked(['action' => 'restore', 'url' => $url]);

    sc_close_lock($lock);
    echo json_encode(['success' => true, 'saved_to_file' => $saved]);
    exit;
}

// --- KEEP REJECTED ---
if ($action === 'keep_rejected') {
    $lock = sc_open_lock(true);
    $state = sc_load_state_unlocked($acceptedFile);
    if (!in_array($url, $state['reviewed'], true)) $state['reviewed'][] = $url;
    $state['undo'][] = ['action' => 'keep_rejected', 'url' => $url, 'ts' => time()];
    $saved = sc_save_state_unlocked($state);
    sc_append_log_unlocked(['action' => 'keep_rejected', 'url' => $url]);
    sc_close_lock($lock);

    echo json_encode(['success' => true, 'saved_to_file' => $saved]);
    exit;
}

// --- Unknown action ---
echo json_encode(['success' => false, 'error' => 'Nieznana akcja: ' . htmlspecialchars($action)]);
