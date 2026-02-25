<?php
/**
 * functions.php - Kompatybilny z nowym formatem bot.py
 * Obsługuje format: Channel, Date, Name, URL, Image, Message ID
 */

// umask 0002: nowe pliki = 664 (rw-rw-r--), katalogi = 775 (rwxrwxr-x)
// Dzięki temu zarówno właściciel jak i grupa www-data mogą pisać do plików.
umask(0002);

/* =========================
   LOAD LINKS (links.txt)
   Format bot.py:
   Channel: nazwa
   Date: dd.mm.yyyy hh:mm
   Name: nazwa
   URL: link
   Image: ścieżka
   Message ID: id
   ----------------
   ========================= */
function loadLinks($filename) {
    if (!file_exists($filename)) return [];

    $content = file_get_contents($filename);
    $blocks = explode('----------------', $content);
    $links = [];

    foreach ($blocks as $block) {
        $block = trim($block);
        if ($block === '') continue;

        $current = [
            'channel'    => '',
            'date'       => '',
            'timestamp'  => 0,
            'name'       => '',
            'url'        => '',
            'image'      => '',
            'message_id' => ''
        ];

        $lines = explode("\n", $block);
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') continue;

            // Channel: ...
            if (preg_match('/^Channel:\s*(.+)$/i', $line, $m)) {
                $current['channel'] = trim($m[1]);
                continue;
            }

            // Date: dd.mm.yyyy hh:mm
            if (preg_match('/^Date:\s*(.+)$/i', $line, $m)) {
                $dateStr = trim($m[1]);
                $current['date'] = $dateStr;
                
                // Parse timestamp
                $dt = DateTime::createFromFormat('d.m.Y H:i', $dateStr);
                $current['timestamp'] = $dt ? $dt->getTimestamp() : 0;
                continue;
            }

            // Name: ...
            if (preg_match('/^Name:\s*(.+)$/i', $line, $m)) {
                $current['name'] = trim($m[1]);
                continue;
            }

            // URL: ...
            if (preg_match('/^URL:\s*(.+)$/i', $line, $m)) {
                $current['url'] = trim($m[1]);
                continue;
            }

            // Image: ...
            if (preg_match('/^Image:\s*(.+)$/i', $line, $m)) {
                $imgPath = trim($m[1]);
                if ($imgPath !== '' && $imgPath !== 'None' && $imgPath !== 'none') {
                    $current['image'] = $imgPath;
                }
                continue;
            }

            // Message ID: ...
            if (preg_match('/^Message ID:\s*(.+)$/i', $line, $m)) {
                $current['message_id'] = trim($m[1]);
                continue;
            }
        }

        // Dodaj tylko jeśli ma URL
        if (!empty($current['url'])) {
            $key = md5($current['url']);
            $links[$key] = $current;
        }
    }

    // Sortuj po timestamp (najnowsze na górze)
    uasort($links, fn($a, $b) => ($b['timestamp'] ?? 0) <=> ($a['timestamp'] ?? 0));
    
    return $links;
}

/* =========================
   LOAD LINKS WITH DUPLICATES
   ========================= */
function loadLinksWithDuplicates($filename) {
    if (!file_exists($filename)) return [];

    $content = file_get_contents($filename);
    $blocks = explode('----------------', $content);
    $links = [];

    foreach ($blocks as $block) {
        $block = trim($block);
        if ($block === '') continue;

        $current = [
            'channel'    => '',
            'date'       => '',
            'timestamp'  => 0,
            'name'       => '',
            'url'        => '',
            'image'      => '',
            'message_id' => ''
        ];

        $lines = explode("\n", $block);
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') continue;

            if (preg_match('/^Channel:\s*(.+)$/i', $line, $m)) {
                $current['channel'] = trim($m[1]);
                continue;
            }

            if (preg_match('/^Date:\s*(.+)$/i', $line, $m)) {
                $dateStr = trim($m[1]);
                $current['date'] = $dateStr;

                $dt = DateTime::createFromFormat('d.m.Y H:i', $dateStr);
                $current['timestamp'] = $dt ? $dt->getTimestamp() : 0;
                continue;
            }

            if (preg_match('/^Name:\s*(.+)$/i', $line, $m)) {
                $current['name'] = trim($m[1]);
                continue;
            }

            if (preg_match('/^URL:\s*(.+)$/i', $line, $m)) {
                $current['url'] = trim($m[1]);
                continue;
            }

            if (preg_match('/^Image:\s*(.+)$/i', $line, $m)) {
                $imgPath = trim($m[1]);
                if ($imgPath !== '' && $imgPath !== 'None' && $imgPath !== 'none') {
                    $current['image'] = $imgPath;
                }
                continue;
            }

            if (preg_match('/^Message ID:\s*(.+)$/i', $line, $m)) {
                $current['message_id'] = trim($m[1]);
                continue;
            }
        }

        if (!empty($current['url'])) {
            $links[] = $current;
        }
    }

    usort($links, fn($a, $b) => ($b['timestamp'] ?? 0) <=> ($a['timestamp'] ?? 0));

    return $links;
}

/* =========================
   FALLBACK - stary format
   Dla kompatybilności wstecznej
   ========================= */
function loadLinksOldFormat($filename) {
    if (!file_exists($filename)) return [];

    $lines = file($filename, FILE_IGNORE_NEW_LINES);
    $links = [];
    $current = null;

    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '') continue;

        // Stary format: Channel, [date]
        if (preg_match('/^(.+?),\s*\[(\d{2}\.\d{2}\.\d{4}\s+\d{2}:\d{2})\]$/', $line, $m)) {
            if ($current && !empty($current['url'])) {
                $links[md5($current['url'])] = $current;
            }

            $dt = DateTime::createFromFormat('d.m.Y H:i', $m[2]);
            $current = [
                'channel'   => trim($m[1]),
                'date'      => $m[2],
                'timestamp' => $dt ? $dt->getTimestamp() : 0,
                'name'      => '',
                'url'       => '',
                'image'     => ''
            ];
            continue;
        }

        if (!$current) continue;

        // image: ...
        if (stripos($line, 'image:') === 0) {
            $imgPath = trim(substr($line, 6));
            if ($imgPath !== '') {
                $current['image'] = $imgPath;
            }
            continue;
        }

        // URL
        if (preg_match('/^https?:\/\/\S+/i', $line)) {
            if ($current['url'] === '') {
                $current['url'] = $line;
            }
            continue;
        }

        // Name
        if ($current['name'] === '' && strlen($line) < 150 && $line !== '') {
            $current['name'] = $line;
            continue;
        }
    }

    if ($current && !empty($current['url'])) {
        $links[md5($current['url'])] = $current;
    }

    uasort($links, fn($a, $b) => ($b['timestamp'] ?? 0) <=> ($a['timestamp'] ?? 0));
    return $links;
}

/* =========================
   SIMPLE LISTS
   ========================= */
function loadSimpleList($filename) {
    if (!file_exists($filename)) return [];
    
    $lines = file($filename, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    $result = [];
    
    foreach ($lines as $line) {
        $line = trim($line);
        // Pomijaj komentarze i puste linie
        if ($line === '' || $line[0] === '#') continue;
        
        // Jeśli linia zawiera URL (może być z tekstem)
        if (preg_match('/https?:\/\/[^\s]+/i', $line, $matches)) {
            $result[] = $matches[0];
        } elseif (strpos($line, 'http') === 0) {
            // Cała linia to URL
            $result[] = $line;
        }
    }
    
    return array_values(array_unique($result));
}

function appendToList($filename, $url) {
    $url = trim($url);
    if ($url === '') return false;
    
    $list = loadSimpleList($filename);
    if (!in_array($url, $list, true)) {
        file_put_contents($filename, $url . "\n", FILE_APPEND | LOCK_EX);
    }
    return true;
}

/* =========================
   SKIPPED LINKS
   ========================= */
function loadSkipped($filename) {
    if (!file_exists($filename)) return [];

    $lines = file($filename, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    $skipped = [];

    foreach ($lines as $line) {
        $parts = explode('|', $line);
        $url = trim($parts[0] ?? '');
        $timestamp = (int)($parts[1] ?? 0);
        if ($url !== '') {
            $skipped[$url] = $timestamp;
        }
    }

    return $skipped;
}

/* =========================
   PENDING
   ========================= */
function getPendingLinks($links, $accepted, $rejected, $includeSkipped = false) {
    $acceptedSet = array_flip($accepted);
    $rejectedSet = array_flip($rejected);

    // Wczytaj skipped
    $skipped = loadSkipped(__DIR__ . '/skipped.txt');

    $pending = [];
    $skippedLinks = [];

    foreach ($links as $key => $link) {
        $url = $link['url'] ?? '';

        // Pomiń zaakceptowane i odrzucone
        if (isset($acceptedSet[$url]) || isset($rejectedSet[$url])) {
            continue;
        }

        // Rozdziel skipped od normalnych
        if (isset($skipped[$url])) {
            $link['_skipped_at'] = $skipped[$url];
            $skippedLinks[$key] = $link;
        } else {
            $pending[$key] = $link;
        }
    }

    // Skipped idą na koniec (posortowane po czasie skip)
    if (!empty($skippedLinks)) {
        uasort($skippedLinks, fn($a, $b) => ($a['_skipped_at'] ?? 0) <=> ($b['_skipped_at'] ?? 0));
        $pending = array_merge($pending, $skippedLinks);
    }

    return $pending;
}

/* =========================
   LAST ACTION (dla UNDO)
   ========================= */
function getLastAction() {
    $file = __DIR__ . '/last_action.json';
    if (!file_exists($file)) return null;

    $data = json_decode(file_get_contents($file), true);
    if (!$data || empty($data['url'])) return null;

    // Tylko akcje z ostatnich 5 minut można cofnąć
    if (time() - ($data['timestamp'] ?? 0) > 300) {
        @unlink($file);
        return null;
    }

    return $data;
}

/* =========================
   STATS
   ========================= */
function getStats() {
    $links = loadLinks(__DIR__ . '/links.txt');
    $accepted = loadSimpleList(__DIR__ . '/accepted.txt');
    $rejected = loadSimpleList(__DIR__ . '/rejected.txt');
    $pending = getPendingLinks($links, $accepted, $rejected);

    $total = count($links);
    $processed = count($accepted) + count($rejected);

    return [
        'total'     => $total,
        'pending'   => count($pending),
        'accepted'  => count($accepted),
        'rejected'  => count($rejected),
        'progress'  => $total > 0 ? round($processed / $total * 100, 1) : 0
    ];
}

/* =========================
   FIND SIMILAR NAMES
   ========================= */
function findSimilarNames($links, $threshold = 75) {
    $names = [];
    foreach ($links as $key => $link) {
        $name = trim($link['name'] ?? '');
        if ($name !== '') {
            $names[$key] = mb_strtolower($name);
        }
    }

    $similar = [];
    $keys = array_keys($names);
    $count = count($keys);

    // Limit sprawdzania do pierwszych 500 dla wydajności
    $limit = min($count, 500);

    for ($i = 0; $i < $limit; $i++) {
        for ($j = $i + 1; $j < $limit; $j++) {
            $name1 = $names[$keys[$i]];
            $name2 = $names[$keys[$j]];

            // Szybkie odrzucenie - różnica długości > 50%
            $len1 = strlen($name1);
            $len2 = strlen($name2);
            if (abs($len1 - $len2) > max($len1, $len2) * 0.5) {
                continue;
            }

            similar_text($name1, $name2, $percent);

            if ($percent >= $threshold) {
                $similar[] = [
                    'name1' => $links[$keys[$i]]['name'],
                    'name2' => $links[$keys[$j]]['name'],
                    'similarity' => round($percent)
                ];

                // Limit wyników
                if (count($similar) >= 20) {
                    return $similar;
                }
            }
        }
    }

    // Sortuj po podobieństwie malejąco
    usort($similar, fn($a, $b) => $b['similarity'] <=> $a['similarity']);

    return $similar;
}

/* =========================
   FALLBACK mb_strtolower
   ========================= */
if (!function_exists('mb_strtolower')) {
    function mb_strtolower($s) { 
        return strtolower($s); 
    }
}

if (!function_exists('mb_substr')) {
    function mb_substr($s, $start, $length = null) {
        return $length === null ? substr($s, $start) : substr($s, $start, $length);
    }
}
