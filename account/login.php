<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/customer-auth.php';
require_once __DIR__ . '/../includes/captcha.php';
maybe_show_maintenance_page();

if (!empty($_SESSION['customer_id'])) {
    header('Location: ' . BASE_URL . 'account/index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (verify_csrf()) {
        $email = trim($_POST['email'] ?? '');
        $pass  = $_POST['password'] ?? '';
        if ($captchaErr = captcha_verify('customer_login')) {
            set_flash('error', $captchaErr);
        } else {
            // Redirects on success (to the code page when OTP is on)
            set_flash('error', begin_customer_login($email, $pass, BASE_URL . 'account/index.php', !empty($_POST['remember'])));
        }
    }
}
$flash = get_flash();

include __DIR__ . '/../includes/header.php';
?>

<section class="cart-page">
    <div class="container">
        <h1 class="cart-page-title">Login</h1>

        <div class="account-card" style="max-width:480px;">
            <?php if ($flash): ?>
                <div class="flash <?= e($flash['type']) ?>" style="margin-bottom:16px;"><?= e($flash['msg']) ?></div>
            <?php endif; ?>

            <form method="post" class="contact-form">
                <?= csrf_field() ?>
                <div class="form-field">
                    <label>Email Address</label>
                    <input type="email" name="email" required autofocus>
                </div>
                <div class="form-field">
                    <label>Password</label>
                    <input type="password" name="password" required>
                </div>
                <div class="form-field">
                    <label style="display:flex;align-items:center;gap:8px;font-weight:400;cursor:pointer;">
                        <input type="checkbox" name="remember" value="1" style="width:auto;margin:0;">
                        Remember me for 30 days
                    </label>
                </div>
                <?= captcha_field('customer_login') ?>
                <button type="submit" class="btn-dark" style="width:100%;">Log In</button>
            </form>

            <p style="margin-top:14px;font-size:13.5px;text-align:right;">
                <a href="<?= BASE_URL ?>account/forgot-password.php" style="color:var(--muted);">Forgot password?</a>
            </p>

            <p style="margin-top:18px;font-size:13.5px;color:var(--muted);">
                Don't have an account? <a href="<?= BASE_URL ?>account/register.php" style="color:var(--gold);">Create one</a>
            </p>
        </div>
    </div>
</section>

<?php include __DIR__ . '/../includes/footer.php'; ?>
