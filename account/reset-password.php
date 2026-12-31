<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/customer-auth.php';
require_once __DIR__ . '/../includes/password-reset.php';
maybe_show_maintenance_page();

$token    = (string) ($_GET['token'] ?? ($_POST['token'] ?? ''));
$customer = $token !== '' ? find_password_reset_user('customer', $token) : false;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $customer) {
    if (verify_csrf()) {
        $err = complete_password_reset('customer', $customer['id'], $_POST['new_password'] ?? '', $_POST['confirm_password'] ?? '');
        if ($err) {
            set_flash('error', $err);
        } else {
            set_flash('success', 'Your password has been reset. You can now log in.');
            header('Location: ' . BASE_URL . 'account/login.php');
            exit;
        }
    }
}
$flash = get_flash();

$pageTitle = 'Reset Password';
include __DIR__ . '/../includes/header.php';
?>

<section class="cart-page">
    <div class="container">
        <h1 class="cart-page-title">Reset Password</h1>

        <div class="account-card" style="max-width:480px;">
            <?php if ($flash): ?>
                <div class="flash <?= e($flash['type']) ?>" style="margin-bottom:16px;"><?= e($flash['msg']) ?></div>
            <?php endif; ?>

            <?php if (!$customer): ?>
                <div class="flash error" style="margin-bottom:16px;">This reset link is invalid or has expired.</div>
                <a href="<?= BASE_URL ?>account/forgot-password.php" class="btn-dark" style="display:block;text-align:center;">Request a new link</a>
            <?php else: ?>
                <form method="post" class="contact-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="token" value="<?= e($token) ?>">
                    <div class="form-field">
                        <label>New Password (min 8 characters)</label>
                        <input type="password" name="new_password" required minlength="8" autofocus>
                    </div>
                    <div class="form-field">
                        <label>Confirm New Password</label>
                        <input type="password" name="confirm_password" required minlength="8">
                    </div>
                    <button type="submit" class="btn-dark" style="width:100%;">Set New Password</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php include __DIR__ . '/../includes/footer.php'; ?>
