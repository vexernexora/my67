<?php
/**
 * second_chance_store.php
 * Reliable file-based storage for "Second Chance" progress.
 */

function sc_get_store_dir(): string {
    $base = __DIR__;

    $dataDir = $base . '/.data';
    $scDir = $dataDir . '/second_chance';
    if (!is_dir($scDir)) {
        @mkdir($scDir, 0775, true);
        // SGID: nowe pliki w katalogu dziedziczą grupę www-data
        @chmod($dataDir, 02775);
        @chmod($scDir, 02775);
    }
    if (is_dir($scDir) && is_writable($scDir)) return $scDir;

    if (is_dir($dataDir) && is_writable($dataDir)) return $dataDir;

    if (is_writable($base)) return $base;

    $tmp = rtrim(sys_get_temp_dir(), '/\\') . '/gess_second_chance';
    if (!is_dir($tmp)) {
        @mkdir($tmp, 0775, true);
        @chmod($tmp, 02775);
    }
    return $tmp;
}

function sc_paths(): array {
    $dir = sc_get_store_dir();
    return [
        'dir'   => $dir,
        'state' => $dir . '/sc_state.json',
        'log'   => $dir . '/sc_log.jsonl',
        'lock'  => $dir . '/sc_lock',
    ];
}

function sc_legacy_reviewed_candidates(): array {
    $candidates = [
        __DIR__ . '/sc_progress.txt',
        __DIR__ . '/.data/sc_progress.txt',
        rtrim(sys_get_temp_dir(), '/\\') . '/sc_progress.txt',
    ];
    return $candidates;
}

function sc_find_legacy_reviewed_file(): ?string {
    foreach (sc_legacy_reviewed_candidates() as $file) {
        if (file_exists($file)) return $file;
    }
    return null;
}

function sc_open_lock(bool $exclusive) {
    $paths = sc_paths();
    $handle = @fopen($paths['lock'], 'c');
    if (!$handle) return null;
    if (!@flock($handle, $exclusive ? LOCK_EX : LOCK_SH)) {
        @fclose($handle);
        return null;
    }
    return $handle;
}

function sc_close_lock($handle): void {
    if ($handle) {
        @flock($handle, LOCK_UN);
        @fclose($handle);
    }
}

function sc_read_json_file(string $file): ?array {
    if (!file_exists($file)) return null;
    $raw = @file_get_contents($file);
    if ($raw === false || $raw === '') return null;
    $data = json_decode($raw, true);
    return is_array($data) ? $data : null;
}

function sc_write_json_atomic(string $file, array $data): bool {
    $dir = dirname($file);
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }

    $tmp = $file . '.tmp';
    $payload = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    if ($payload === false) return false;

    $ok = @file_put_contents($tmp, $payload, LOCK_EX);
    if ($ok === false) return false;

    // Jawnie 664: rename zachowuje uprawnienia tmp, więc ustawiamy przed rename
    @chmod($tmp, 0664);

    if (file_exists($file)) {
        @unlink($file);
    }
    return @rename($tmp, $file);
}

function sc_normalize_state(array $state): array {
    $reviewed = array_values(array_unique(array_filter($state['reviewed'] ?? [])));
    $restored = array_values(array_unique(array_filter($state['restored'] ?? [])));
    $undo = $state['undo'] ?? [];
    if (!is_array($undo)) $undo = [];

    return [
        'version'    => 1,
        'updated_at' => time(),
        'reviewed'   => $reviewed,
        'restored'   => $restored,
        'undo'       => $undo,
    ];
}

function sc_rebuild_state_from_log(string $logFile): array {
    if (!file_exists($logFile)) return sc_normalize_state([]);

    $state = sc_normalize_state([]);
    $undo = [];

    $fh = @fopen($logFile, 'r');
    if (!$fh) return $state;

    while (($line = fgets($fh)) !== false) {
        $line = trim($line);
        if ($line === '') continue;
        $event = json_decode($line, true);
        if (!is_array($event)) continue;

        $action = $event['action'] ?? '';
        $url = trim($event['url'] ?? '');
        if ($url === '') continue;

        if ($action === 'restore') {
            if (!in_array($url, $state['reviewed'], true)) $state['reviewed'][] = $url;
            if (!in_array($url, $state['restored'], true)) $state['restored'][] = $url;
            $undo[] = ['action' => 'restore', 'url' => $url, 'ts' => $event['ts'] ?? time()];
        } elseif ($action === 'keep_rejected') {
            if (!in_array($url, $state['reviewed'], true)) $state['reviewed'][] = $url;
            $undo[] = ['action' => 'keep_rejected', 'url' => $url, 'ts' => $event['ts'] ?? time()];
        } elseif ($action === 'undo') {
            $prev = $event['prev_action'] ?? '';
            if ($prev === 'restore') {
                $state['reviewed'] = array_values(array_filter($state['reviewed'], fn($u) => $u !== $url));
                $state['restored'] = array_values(array_filter($state['restored'], fn($u) => $u !== $url));
            } elseif ($prev === 'keep_rejected') {
                $state['reviewed'] = array_values(array_filter($state['reviewed'], fn($u) => $u !== $url));
            }
            array_pop($undo);
        }
    }
    @fclose($fh);

    $state['undo'] = $undo;
    return sc_normalize_state($state);
}

function sc_load_state_unlocked(?string $acceptedFile = null): array {
    $paths = sc_paths();
    $state = sc_read_json_file($paths['state']);

    if (!$state) {
        $state = sc_rebuild_state_from_log($paths['log']);
    } else {
        $state = sc_normalize_state($state);
    }

    $legacy = sc_find_legacy_reviewed_file();
    if ($legacy && empty($state['reviewed'])) {
        $lines = file($legacy, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (is_array($lines) && count($lines) > 0) {
            $state['reviewed'] = array_values(array_unique(array_map('trim', $lines)));
        }
    }

    if ($acceptedFile && file_exists($acceptedFile) && empty($state['restored']) && !empty($state['reviewed'])) {
        $accepted = file($acceptedFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (is_array($accepted)) {
            $accepted = array_values(array_unique(array_map('trim', $accepted)));
            $state['restored'] = array_values(array_intersect($state['reviewed'], $accepted));
        }
    }

    return sc_normalize_state($state);
}

function sc_save_state_unlocked(array $state): bool {
    $paths = sc_paths();
    $state = sc_normalize_state($state);
    return sc_write_json_atomic($paths['state'], $state);
}

function sc_append_log_unlocked(array $event): bool {
    $paths = sc_paths();
    $event['ts'] = $event['ts'] ?? time();
    $line = json_encode($event, JSON_UNESCAPED_UNICODE);
    if ($line === false) return false;
    return file_put_contents($paths['log'], $line . "\n", FILE_APPEND | LOCK_EX) !== false;
}

function sc_load_state(?string $acceptedFile = null): array {
    $lock = sc_open_lock(false);
    $state = sc_load_state_unlocked($acceptedFile);
    sc_close_lock($lock);
    return $state;
}

function sc_reset_state(): void {
    $lock = sc_open_lock(true);
    $paths = sc_paths();

    @unlink($paths['state']);
    @unlink($paths['log']);

    foreach (sc_legacy_reviewed_candidates() as $file) {
        @unlink($file);
    }

    sc_close_lock($lock);
}
