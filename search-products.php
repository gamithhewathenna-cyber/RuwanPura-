<?php
require_once __DIR__ . '/includes/functions.php';

header('Content-Type: application/json; charset=utf-8');

// Keep the maintenance gate's spirit without rendering its HTML page — an
// admin browsing while maintenance mode is on should still get live results.
if (setting('maintenance_mode') === '1' && empty($_SESSION['admin_id'])) {
    echo json_encode([]);
    exit;
}

$q = substr(trim((string) ($_GET['q'] ?? '')), 0, 100);
$rows = search_products($q, 8);

$results = array_map(function ($r) {
    // Short spec line so size-based searches ("5mm round") show why a stone matched
    $meta = [];
    if ($r['weight'] !== null) $meta[] = $r['weight'] . ' ct';
    if (!empty($r['dimensions'])) $meta[] = preg_replace('/\s*mm\s*$/i', '', $r['dimensions']) . ' mm';
    if (!empty($r['shape_name'])) $meta[] = $r['shape_name'];

    return [
        'name'  => $r['name'],
        'meta'  => implode(' · ', $meta),
        'thumb' => $r['thumb'] ? UPLOAD_URL . $r['thumb'] : '',
        'url'   => BASE_URL . 'gemstone.php?slug=' . urlencode($r['slug']),
    ];
}, $rows);

echo json_encode($results);
