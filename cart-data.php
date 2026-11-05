<?php
/**
 * AJAX endpoint: given a list of product ids, return server-checked details,
 * availability and stock for each (cart.php, checkout.php). Prices are on
 * request only, so none are sent to the browser.
 */
require_once __DIR__ . '/includes/functions.php';

header('Content-Type: application/json');

$raw = file_get_contents('php://input');
$payload = json_decode($raw, true);
$ids = array_values(array_unique(array_filter(array_map('intval', $payload['ids'] ?? []))));

$items = [];
if ($ids) {
    $in = implode(',', array_fill(0, count($ids), '?'));
    $stmt = db()->prepare("SELECT * FROM products WHERE id IN ($in)");
    $stmt->execute($ids);
    $rows = $stmt->fetchAll();
    $byId = [];
    foreach ($rows as $r) $byId[(int) $r['id']] = $r;

    $statusLabels = product_status_labels();

    foreach ($ids as $id) {
        if (!isset($byId[$id])) {
            $items[] = ['id' => $id, 'found' => false, 'available' => false];
            continue;
        }
        $p = $byId[$id];
        $images  = get_product_images($id);
        $shapeName = lookup_name('gem_shapes', $p['shape_id']);

        $stock = (int) ($p['quantity'] ?? 1);

        $items[] = [
            'id'            => $id,
            'found'         => true,
            'name'          => $p['name'],
            'slug'          => $p['slug'],
            'weight'        => $p['weight'],
            'shape'         => $shapeName,
            'image'         => $images ? UPLOAD_URL . $images[0]['image'] : '',
            'status'        => $p['status'],
            'status_label'  => $statusLabels[$p['status']] ?? $p['status'],
            'stock'         => $stock,
            'available'     => $p['is_active'] == 1 && $p['status'] === 'available' && $stock > 0,
        ];
    }
}

echo json_encode(['items' => $items]);
