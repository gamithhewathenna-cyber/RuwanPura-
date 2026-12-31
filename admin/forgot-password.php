<?php
require_once __DIR__ . '/auth.php';

if (!empty($_SESSION['admin_id'])) {
    header('Location: ' . BASE_URL . 'admin/index.php');
    exit;
}

require_once __DIR__ . '/../includes/password-reset.php';
require_once __DIR__ . '/../includes/captcha.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (verify_csrf()) {
        // One request per minute per browser, so the form can't flood an inbox
        if ($captchaErr = captcha_verify('admin_forgot')) {
            set_flash('error', $captchaErr);
        } elseif (time() - ($_SESSION['pw_reset_last'] ?? 0) < 60) {
            set_flash('error', 'Please wait a minute before requesting another reset link.');
        } else {
            $_SESSION['pw_reset_last'] = time();
            request_password_reset('admin', $_POST['email'] ?? '');
            set_flash('success', 'If that email belongs to an admin account, a reset link has been sent to it. The link is valid for 1 hour — check your spam folder too.');
        }
    }
    header('Location: ' . BASE_URL . 'admin/forgot-password.php');
    exit;
}
$flash = get_flash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password — Admin</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/admin.css">
</head>
<body>
<div class="login-wrap">
    <div class="login-card">
        <h1>Reset Password</h1>
        <p class="sub">Enter your email to receive a reset link</p>

        <?php if ($flash): ?>
            <div class="flash <?= e($flash['type']) ?>"><?= e($flash['msg']) ?></div>
        <?php endif; ?>

        <form method="post">
            <?= csrf_field() ?>
            <div class="form-group">
                <label>Email Address</label>
                <input type="email" name="email" class="form-control" required autofocus>
            </div>
            <?= captcha_field('admin_forgot', 'admin') ?>
            <button type="submit" class="btn btn-primary btn-block">Send Reset Link</button>
        </form>

        <p style="text-align:center;margin-top:18px;">
            <a href="<?= BASE_URL ?>admin/login.php" style="font-size:13px;color:#6b7280;">← Back to login</a>
        </p>
    </div>
</div>
</body>
</html>
