<?php
$page_title = 'Customers';
require_once __DIR__ . '/auth.php';
require_admin();
require_once __DIR__ . '/form-helpers.php';
require_role('customers'); // full Administrators only

// Search by name, email, phone or country
$q = trim($_GET['q'] ?? '');
$hasWechat = ensure_wechat_columns();
$sql = "SELECT c.*, (SELECT COUNT(*) FROM orders o WHERE o.customer_id = c.id) AS order_count FROM customers c";
$params = [];
if ($q !== '') {
    $sql .= " WHERE c.full_name LIKE ? OR c.email LIKE ? OR c.phone LIKE ? OR c.country LIKE ?" . ($hasWechat ? " OR c.wechat_id LIKE ?" : "");
    $like = '%' . $q . '%';
    $params = array_fill(0, $hasWechat ? 5 : 4, $like);
}
$sql .= " ORDER BY c.created_at DESC";
$stmt = db()->prepare($sql);
$stmt->execute($params);
$customers = $stmt->fetchAll();
$total = (int) db()->query("SELECT COUNT(*) FROM customers")->fetchColumn();

require_once __DIR__ . '/layout-top.php';
?>

<div class="card">
    <div class="card-head-row">
        <h2>Customers <span style="font-weight:400;color:var(--muted);font-size:15px;">(<?= $total ?> registered)</span></h2>
        <form method="get" style="display:flex;gap:8px;">
            <input type="search" name="q" class="form-control" value="<?= e($q) ?>" placeholder="Search name, email, phone, WeChat…" style="width:240px;">
            <button type="submit" class="btn btn-sm">Search</button>
            <?php if ($q !== ''): ?><a href="<?= BASE_URL ?>admin/customers.php" class="btn btn-sm">Clear</a><?php endif; ?>
        </form>
    </div>
    <p class="card-sub">Every registered customer account. Open a customer to see their details and orders, set a new password, send a reset link, or delete the account.</p>

    <table class="items-table">
        <thead><tr><th>Name</th><th>Email</th><th>Phone</th><th>WeChat ID</th><th>Country</th><th>Orders</th><th>Joined</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($customers as $c): ?>
            <tr>
                <td><a href="<?= BASE_URL ?>admin/customers-edit.php?id=<?= (int)$c['id'] ?>" style="font-weight:600;color:var(--dark);"><?= e($c['full_name']) ?></a></td>
                <td><?= e($c['email']) ?></td>
                <td><?= e($c['phone'] ?: '—') ?></td>
                <td><?= e(($c['wechat_id'] ?? '') ?: '—') ?></td>
                <td><?= e($c['country'] ?: '—') ?></td>
                <td><?= (int) $c['order_count'] ?></td>
                <td><?= e(date('M j, Y', strtotime($c['created_at']))) ?></td>
                <td>
                    <div class="row-actions">
                        <a href="<?= BASE_URL ?>admin/customers-edit.php?id=<?= (int)$c['id'] ?>" class="btn btn-sm">Manage</a>
                        <form method="post" action="<?= BASE_URL ?>admin/customers-edit.php?id=<?= (int)$c['id'] ?>">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="send_reset">
                            <input type="hidden" name="return" value="list">
                            <button type="submit" class="btn btn-sm" title="Email a password reset link">Send Reset Link</button>
                        </form>
                        <form method="post" action="<?= BASE_URL ?>admin/customers-edit.php?id=<?= (int)$c['id'] ?>"
                              onsubmit="return confirm('Delete the account of <?= e(addslashes($c['full_name'])) ?>? They will no longer be able to log in. Their past orders are kept.')">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="return" value="list">
                            <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                        </form>
                    </div>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$customers): ?>
            <tr><td colspan="8" style="color:var(--muted);text-align:center;padding:24px;">
                <?= $q !== '' ? 'No customers match "' . e($q) . '".' : 'No customers have registered yet.' ?>
            </td></tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<?php require_once __DIR__ . '/layout-bottom.php'; ?>
