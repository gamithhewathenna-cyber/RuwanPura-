<?php
$page_title = 'Customer Details';
require_once __DIR__ . '/auth.php';
require_admin();
require_once __DIR__ . '/form-helpers.php';
require_role('customers'); // full Administrators only
require_once __DIR__ . '/../includes/order-functions.php';
require_once __DIR__ . '/../includes/password-reset.php';

$id = (int) ($_GET['id'] ?? 0);
$stmt = db()->prepare("SELECT * FROM customers WHERE id = ?");
$stmt->execute([$id]);
$customer = $stmt->fetch();

if (!$customer) {
    set_flash('error', 'That customer account no longer exists.');
    header('Location: ' . BASE_URL . 'admin/customers.php');
    exit;
}

// ---- Account actions (also posted from the Customers list) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $back = ($_POST['return'] ?? '') === 'list'
        ? BASE_URL . 'admin/customers.php'
        : BASE_URL . 'admin/customers-edit.php?id=' . $id;

    if (verify_csrf()) {
        $action = $_POST['action'] ?? '';

        if ($action === 'send_reset') {
            if (request_password_reset('customer', $customer['email'])) {
                set_flash('success', 'Password reset link emailed to ' . $customer['email'] . '. It is valid for 1 hour.');
            } else {
                set_flash('error', 'Could not send the reset email to ' . $customer['email'] . ': ' . (mail_last_error() ?: 'unknown error') . ' — check Website Settings → Email Sending.');
            }
        }
        elseif ($action === 'set_password') {
            $err = complete_password_reset('customer', $id, $_POST['new_password'] ?? '', $_POST['confirm_password'] ?? '');
            if ($err) {
                set_flash('error', $err);
            } else {
                $msg = 'New password set for ' . $customer['full_name'] . '.';
                if (!empty($_POST['notify_customer'])) {
                    $siteName = setting('site_name', 'Ruwanpura Gems');
                    $loginUrl = (defined('SITE_URL') ? rtrim(SITE_URL, '/') . '/' : site_url()) . 'account/login.php';
                    $sent = send_mail($customer['email'], "Your password was changed — $siteName",
                        "Hello {$customer['full_name']},\n\n"
                        . "The password for your $siteName account has been changed by our team.\n\n"
                        . "Your new password: " . $_POST['new_password'] . "\n\n"
                        . "Log in here: $loginUrl\n\n"
                        . "For your security, please change it after logging in (My Account → Change Password).\n\n"
                        . "Best regards,\n$siteName",
                        ['reply_to' => setting('admin_email')]);
                    $msg .= $sent ? ' The customer has been emailed the new password.' : ' (The notification email could not be sent: ' . mail_last_error() . ')';
                }
                set_flash('success', $msg);
            }
        }
        elseif ($action === 'delete') {
            // Orders keep their own copy of the customer's name, email and address,
            // so order history stays intact for the business after deletion.
            db()->prepare("DELETE FROM customers WHERE id = ?")->execute([$id]);
            remember_revoke_all('customer', $id);
            set_flash('success', 'Customer account for ' . $customer['full_name'] . ' (' . $customer['email'] . ') was deleted. Their past orders are kept.');
            $back = BASE_URL . 'admin/customers.php';
        }
    }
    header('Location: ' . $back);
    exit;
}

$ordersStmt = db()->prepare("SELECT * FROM orders WHERE customer_id = ? ORDER BY created_at DESC");
$ordersStmt->execute([$id]);
$orders = $ordersStmt->fetchAll();
$statusLabels = order_status_labels();

require_once __DIR__ . '/layout-top.php';
?>

<div class="card">
    <div class="card-head-row">
        <h2><?= e($customer['full_name']) ?></h2>
        <a href="<?= BASE_URL ?>admin/customers.php" class="btn btn-sm">&larr; Back to Customers</a>
    </div>
    <div class="form-row">
        <div class="form-group"><label>Email</label><p><?= e($customer['email']) ?></p></div>
        <div class="form-group"><label>Phone</label><p><?= e($customer['phone'] ?: '—') ?></p></div>
    </div>
    <div class="form-row">
        <div class="form-group"><label>WeChat ID</label><p><?= e(($customer['wechat_id'] ?? '') ?: '—') ?></p></div>
        <div class="form-group"></div>
    </div>
    <div class="form-row">
        <div class="form-group"><label>Country</label><p><?= e($customer['country'] ?: '—') ?></p></div>
        <div class="form-group"><label>Joined</label><p><?= e(date('M j, Y', strtotime($customer['created_at']))) ?></p></div>
    </div>
</div>

<div class="card">
    <h2>Account Actions</h2>
    <p class="card-sub">Help a customer who can't log in, or remove their account.</p>

    <div class="form-row">
        <div class="form-group">
            <label>Send Password Reset Link</label>
            <p class="hint" style="margin-bottom:10px;">Emails <strong><?= e($customer['email']) ?></strong> a secure link to choose their own new password (valid for 1 hour). Recommended.</p>
            <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="send_reset">
                <button type="submit" class="btn btn-primary btn-sm">Send Reset Link</button>
            </form>
        </div>

        <div class="form-group">
            <label>Set a New Password</label>
            <form method="post" autocomplete="off">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="set_password">
                <input type="password" name="new_password" class="form-control" placeholder="New password (min 8 characters)" minlength="8" required autocomplete="new-password" style="margin-bottom:8px;">
                <input type="password" name="confirm_password" class="form-control" placeholder="Confirm new password" minlength="8" required autocomplete="new-password" style="margin-bottom:8px;">
                <label class="switch-label" style="font-weight:400;margin-bottom:10px;">
                    <input type="checkbox" name="notify_customer" value="1" checked>
                    Email the new password to the customer
                </label>
                <button type="submit" class="btn btn-sm">Set Password</button>
            </form>
        </div>
    </div>

    <div style="border-top:1px solid var(--line);margin-top:8px;padding-top:16px;display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;">
        <p class="hint" style="margin:0;">Deleting removes the login account permanently. Past orders (<?= count($orders) ?>) are kept in Orders.</p>
        <form method="post" onsubmit="return confirm('Permanently delete the account of <?= e(addslashes($customer['full_name'])) ?>? They will no longer be able to log in. Their past orders are kept.')">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="delete">
            <button type="submit" class="btn btn-sm btn-danger">Delete Customer</button>
        </form>
    </div>
</div>

<div class="card">
    <h2>Billing Address</h2>
    <p class="card-sub">
        <?= e($customer['billing_address_line1']) ?><?= $customer['billing_address_line2'] ? ', ' . e($customer['billing_address_line2']) : '' ?><br>
        <?= e(implode(', ', array_filter([$customer['billing_city'], $customer['billing_state'], $customer['billing_postal_code'], $customer['billing_country']]))) ?>
    </p>
</div>

<div class="card">
    <h2>Shipping Address</h2>
    <p class="card-sub">
        <?php if ($customer['shipping_same_as_billing']): ?>
            Same as billing address.
        <?php else: ?>
            <?= e($customer['shipping_address_line1']) ?><?= $customer['shipping_address_line2'] ? ', ' . e($customer['shipping_address_line2']) : '' ?><br>
            <?= e(implode(', ', array_filter([$customer['shipping_city'], $customer['shipping_state'], $customer['shipping_postal_code'], $customer['shipping_country']]))) ?>
        <?php endif; ?>
    </p>
</div>

<div class="card">
    <h2>Order History</h2>
    <table class="items-table">
        <thead><tr><th>Order</th><th>Date</th><th>Status</th><th>Final Total</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($orders as $o): ?>
            <tr>
                <td><?= e($o['order_number']) ?></td>
                <td><?= e(date('M j, Y', strtotime($o['created_at']))) ?></td>
                <td><span class="status-pill st-<?= e($o['order_status']) ?>"><?= e($statusLabels[$o['order_status']] ?? $o['order_status']) ?></span></td>
                <td><?= $o['final_total'] !== null ? format_money($o['final_total']) : '—' ?></td>
                <td><a href="<?= BASE_URL ?>admin/orders-edit.php?id=<?= (int)$o['id'] ?>" class="btn btn-sm">View</a></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$orders): ?>
            <tr><td colspan="5" style="color:var(--muted);text-align:center;padding:24px;">No orders yet.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<?php require_once __DIR__ . '/layout-bottom.php'; ?>
