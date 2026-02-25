<?php
/**
 * Endpoint do dodawania nowych linkow
 */

header('Content-Type: application/json');
require_once 'functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

// Quick add (single link)
if (isset($_POST['url'])) {
    $url = trim($_POST['url']);
    $name = trim($_POST['name'] ?? '');

    if (empty($url)) {
        echo json_encode(['error' => 'URL is required']);
        exit;
    }

    // Validate URL
    if (!filter_var($url, FILTER_VALIDATE_URL)) {
        echo json_encode(['error' => 'Invalid URL']);
        exit;
    }

    // Check for duplicate
    $existing = loadLinks('links.txt');
    $key = md5($url);
    if (isset($existing[$key])) {
        echo json_encode(['error' => 'Link already exists', 'duplicate' => true]);
        exit;
    }

    // Add to file
    $entry = "";
    if (!empty($name)) {
        $entry .= "Manual Add, [" . date('d.m.Y H:i') . "]\n";
        $entry .= $name . "\n";
    }
    $entry .= $url . "\n\n";

    file_put_contents('links.txt', $entry, FILE_APPEND | LOCK_EX);

    echo json_encode(['success' => true, 'added' => 1]);
    exit;
}

// Bulk add (text from Telegram)
if (isset($_POST['text'])) {
    $text = $_POST['text'];

    if (empty($text)) {
        echo json_encode(['error' => 'Text is required']);
        exit;
    }

    // Parse the text to extract links
    $lines = explode("\n", $text);
    $newEntries = [];
    $currentEntry = [];
    $addedCount = 0;

    // Load existing links for duplicate check
    $existing = loadLinks('links.txt');
    $existingUrls = array_column($existing, 'url');

    foreach ($lines as $line) {
        $line = trim($line);
        if (empty($line)) continue;

        // Check if it's a URL
        if (preg_match('/^https?:\/\//i', $line)) {
            // Check for duplicate
            if (!in_array($line, $existingUrls)) {
                $currentEntry['url'] = $line;
                $newEntries[] = $currentEntry;
                $existingUrls[] = $line; // Prevent duplicates within the batch
            }
            $currentEntry = [];
        }
        // Check if it's a date line (start of new entry)
        elseif (preg_match('/^.+,\s*\[\d{2}\.\d{2}\.\d{4}/', $line)) {
            $currentEntry = ['header' => $line];
        }
        // Otherwise it's a name
        else {
            $currentEntry['name'] = $line;
        }
    }

    // Write new entries to file
    if (!empty($newEntries)) {
        $output = "";
        foreach ($newEntries as $entry) {
            if (isset($entry['header'])) {
                $output .= $entry['header'] . "\n";
            } else {
                $output .= "Added, [" . date('d.m.Y H:i') . "]\n";
            }
            if (isset($entry['name'])) {
                $output .= $entry['name'] . "\n";
            }
            $output .= $entry['url'] . "\n\n";
            $addedCount++;
        }

        file_put_contents('links.txt', $output, FILE_APPEND | LOCK_EX);
    }

    echo json_encode([
        'success' => true,
        'added' => $addedCount,
        'skipped_duplicates' => count($lines) - $addedCount
    ]);
    exit;
}

echo json_encode(['error' => 'No data provided']);
