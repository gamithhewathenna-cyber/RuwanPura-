<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/customer-auth.php';
require_once __DIR__ . '/../includes/password-reset.php';
require_once __DIR__ . '/../includes/captcha.php';
maybe_show_maintenance_page();

if (!empty($_SESSION['customer_id'])) {
    header('Location: ' . BASE_URL . 'account/index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (verify_csrf()) {
        // One request per minute per browser, so the form can't flood an inbox
        if ($captchaErr = captcha_verify('customer_forgot')) {
            set_flash('error', $captchaErr);
        } elseif (time() - ($_SESSION['pw_reset_last'] ?? 0) < 60) {
            set_flash('error', 'Please wait a minute before requesting another reset link.');
        } else {
            $_SESSION['pw_reset_last'] = time();
            request_password_reset('customer', $_POST['email'] ?? '');
            set_flash('success', 'If an account exists for that email, we have sent a password reset link to it. The link is valid for 1 hour — please check your spam folder too.');
        }
    }
    header('Location: ' . BASE_URL . 'account/forgot-password.php');
    exit;
}
$flash = get_flash();

$pageTitle = 'Forgot Password';
include __DIR__ . '/../includes/header.php';
?>

<section class="cart-page">
    <div class="container">
        <h1 class="cart-page-title">Forgot Password</h1>

        <div class="account-card" style="max-width:480px;">
            <?php if ($flash): ?>
                <div class="flash <?= e($flash['type']) ?>" style="margin-bottom:16px;"><?= e($flash['msg']) ?></div>
            <?php endif; ?>

            <p style="font-size:14px;color:var(--muted);margin-bottom:18px;">
                Enter the email address you registered with and we'll send you a link to choose a new password.
            </p>

            <form method="post" class="contact-form">
                <?= csrf_field() ?>
                <div class="form-field">
                    <label>Email Address</label>
                    <input type="email" name="email" required autofocus>
                </div>
                <?= captcha_field('customer_forgot') ?>
                <button type="submit" class="btn-dark" style="width:100%;">Send Reset Link</button>
            </form>

            <p style="margin-top:18px;font-size:13.5px;color:var(--muted);">
                Remembered it? <a href="<?= BASE_URL ?>account/login.php" style="color:var(--gold);">Back to login</a>
            </p>
        </div>
    </div>
</section>

<?php include __DIR__ . '/../includes/footer.php'; ?>
