<?php
/**
 * search_api.php
 * Szybkie wyszukiwanie po stronie serwera z cache'em.
 *
 * GET ?q=query&offset=0
 * GET ?info=1   → zwraca tylko { total, cached }
 */

ini_set('display_errors', '0');
error_reporting(0);
set_time_limit(120);
ini_set('memory_limit', '512M');

require_once __DIR__ . '/functions.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

// Fallback: links2.txt → links.txt
if (file_exists(__DIR__ . '/links2.txt')) {
    $linksFile = __DIR__ . '/links2.txt';
    $cacheFile = __DIR__ . '/links2.search_cache.json';
} elseif (file_exists(__DIR__ . '/links.txt')) {
    $linksFile = __DIR__ . '/links.txt';
    $cacheFile = __DIR__ . '/links.search_cache.json';
} else {
    echo json_encode(['results' => [], 'total' => 0, 'decoded' => '', 'error' => 'no_file']);
    exit;
}

// ─── Normalizacja ──────────────────────────────────────────────────────────
function normSearch(string $text): string {
    static $leetMap = [
        '0'=>'o','1'=>'i','2'=>'z','3'=>'e','4'=>'a',
        '5'=>'s','6'=>'g','7'=>'t','8'=>'b','9'=>'g',
        '@'=>'a','$'=>'s','!'=>'i','|'=>'l','('=>'c',
        '+'=>'t','#'=>'h','%'=>'p',
    ];
    static $diacritics = [
        'ą'=>'a','ć'=>'c','ę'=>'e','ł'=>'l','ń'=>'n','ó'=>'o','ś'=>'s','ź'=>'z','ż'=>'z',
        'à'=>'a','á'=>'a','â'=>'a','ã'=>'a','ä'=>'a','å'=>'a','æ'=>'ae',
        'è'=>'e','é'=>'e','ê'=>'e','ë'=>'e',
        'ì'=>'i','í'=>'i','î'=>'i','ï'=>'i',
        'ò'=>'o','ô'=>'o','õ'=>'o','ö'=>'o','ø'=>'o',
        'ù'=>'u','ú'=>'u','û'=>'u','ü'=>'u',
        'ý'=>'y','ÿ'=>'y','ñ'=>'n','ç'=>'c','ß'=>'ss',
        'š'=>'s','č'=>'c','ž'=>'z','ř'=>'r','ě'=>'e','ů'=>'u','ď'=>'d','ť'=>'t','ň'=>'n',
    ];

    $s = mb_strtolower($text);

    // Leet decode
    $s = strtr($s, $leetMap);

    // Strip diacritics (prefer intl, fallback to static map)
    if (function_exists('normalizer_normalize')) {
        $nd = normalizer_normalize($s, Normalizer::FORM_D);
        if ($nd !== false) {
            $s = preg_replace('/\p{Mn}/u', '', $nd);
        }
    } else {
        $s = strtr($s, $diacritics);
    }

    // Multi-char leet substitutions
    $s = str_replace(['ph', 'vv', '><'], ['f', 'w', 'x'], $s);

    // Tylko litery i cyfry
    $s = preg_replace('/[^a-z0-9]+/', ' ', $s);
    return trim(preg_replace('/\s+/', ' ', $s));
}

// ─── Cache ─────────────────────────────────────────────────────────────────
function buildCache(string $linksFile): array {
    $links = loadLinksWithDuplicates($linksFile);
    $cache = [];
    foreach ($links as $link) {
        $searchText = ($link['name'] ?? '') . ' ' . ($link['channel'] ?? '') . ' ' . ($link['url'] ?? '');
        $cache[] = [
            'name'    => $link['name']    ?? '',
            'channel' => $link['channel'] ?? '',
            'date'    => $link['date']    ?? '',
            'url'     => $link['url']     ?? '',
            'image'   => $link['image']   ?? '',
            '_n'      => normSearch($searchText),
        ];
    }
    return $cache;
}

function getCache(string $linksFile, string $cacheFile): array {
    // Użyj cache jeśli świeższy niż plik źródłowy
    if (file_exists($cacheFile) && file_exists($linksFile)
        && filemtime($cacheFile) >= filemtime($linksFile)) {
        $data = json_decode(file_get_contents($cacheFile), true);
        if (is_array($data) && !empty($data)) {
            return $data;
        }
    }
    // Zbuduj cache
    $cache = buildCache($linksFile);
    @file_put_contents(
        $cacheFile,
        json_encode($cache, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        LOCK_EX
    );
    return $cache;
}

// ─── Info endpoint ─────────────────────────────────────────────────────────
if (!empty($_GET['info'])) {
    $cached = file_exists($cacheFile) && filemtime($cacheFile) >= filemtime($linksFile);
    $total  = 0;
    if ($cached) {
        // Szybki count: liczymy tylko przecinki między obiektami w JSON array
        // Otwieramy plik strumieniowo żeby nie ładować całości
        $fh = @fopen($cacheFile, 'r');
        if ($fh) {
            $count = 0;
            while (($line = fgets($fh)) !== false) {
                $count += substr_count($line, '"url":');
            }
            fclose($fh);
            $total = $count;
        }
    } else {
        // Proxy count przez separatory w pliku źródłowym (strumieniowo)
        $fh = @fopen($linksFile, 'r');
        if ($fh) {
            $count = 0;
            while (($line = fgets($fh)) !== false) {
                if (strpos($line, '----------------') !== false) $count++;
            }
            fclose($fh);
            $total = $count;
        }
    }
    echo json_encode(['total' => $total, 'cached' => $cached, 'file' => basename($linksFile)]);
    exit;
}

// ─── Rebuild cache endpoint ────────────────────────────────────────────────
if (!empty($_GET['rebuild'])) {
    $cache = buildCache($linksFile);
    @file_put_contents(
        $cacheFile,
        json_encode($cache, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        LOCK_EX
    );
    echo json_encode(['success' => true, 'total' => count($cache)]);
    exit;
}

// ─── Search ────────────────────────────────────────────────────────────────
$q      = trim($_GET['q'] ?? '');
$offset = max(0, (int)($_GET['offset'] ?? 0));
$limit  = 50;

if (strlen($q) < 1) {
    echo json_encode(['results' => [], 'total' => 0, 'decoded' => '']);
    exit;
}

$normQ  = normSearch($q);
$tokens = array_values(array_filter(explode(' ', $normQ), fn($t) => strlen($t) > 0));

if (empty($tokens)) {
    echo json_encode(['results' => [], 'total' => 0, 'decoded' => $normQ]);
    exit;
}

$cache      = getCache($linksFile, $cacheFile);
$allMatches = [];

foreach ($cache as $item) {
    $hay = $item['_n'];
    foreach ($tokens as $t) {
        if (strpos($hay, $t) === false) continue 2;
    }
    $allMatches[] = $item;
}

$total  = count($allMatches);
$slice  = array_slice($allMatches, $offset, $limit);

$results = [];
foreach ($slice as $item) {
    $results[] = [
        'name'    => $item['name'],
        'channel' => $item['channel'],
        'date'    => $item['date'],
        'url'     => $item['url'],
        'image'   => $item['image'],
    ];
}

// Pokaż zdekodowane zapytanie tylko gdy różni się od oryginału
$showDecoded = (normSearch($q) !== mb_strtolower($q)) ? $normQ : '';

echo json_encode([
    'results' => $results,
    'total'   => $total,
    'decoded' => $showDecoded,
    'hasMore' => ($offset + $limit) < $total,
    'offset'  => $offset,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
