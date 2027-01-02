<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../includes/otp.php';

if (!empty($_SESSION['admin_id'])) {
    header('Location: ' . BASE_URL . 'admin/index.php');
    exit;
}
if (!otp_pending('admin')) {
    header('Location: ' . BASE_URL . 'admin/login.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (verify_csrf()) {
        if (($_POST['action'] ?? '') === 'resend') {
            $err = otp_resend('admin');
            set_flash($err ? 'error' : 'success', $err ?: 'A new code has been sent.');
        } elseif (($_POST['action'] ?? '') === 'cancel') {
            otp_clear('admin');
            header('Location: ' . BASE_URL . 'admin/login.php');
            exit;
        } else {
            $res = otp_verify('admin', $_POST['code'] ?? '');
            if (!empty($res['ok']) && login_admin_session($res['user_id'])) {
                if (!empty($res['extra']['remember'])) remember_issue('admin', $res['user_id']);
                header('Location: ' . BASE_URL . 'admin/index.php');
                exit;
            }
            set_flash('error', $res['error'] ?? 'Could not sign you in. Please try again.');
            if (!empty($res['restart'])) {
                header('Location: ' . BASE_URL . 'admin/login.php');
                exit;
            }
        }
    }
    header('Location: ' . BASE_URL . 'admin/login-verify.php');
    exit;
}

$pending = otp_pending('admin');
$flash   = get_flash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Verify Login — Admin</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/admin.css">
</head>
<body>
<div class="login-wrap">
    <div class="login-card">
        <div class="logo">
            <img src="<?= logo_url() ?>" alt="Logo" onerror="this.style.display='none'">
        </div>
        <h1>Check Your Email</h1>
        <p class="sub">We sent a 6-digit code to <strong><?= e(otp_mask_email($pending['email'])) ?></strong></p>

        <?php if ($flash): ?>
            <div class="flash <?= e($flash['type']) ?>"><?= e($flash['msg']) ?></div>
        <?php endif; ?>

        <form method="post" autocomplete="off">
            <?= csrf_field() ?>
            <div class="form-group">
                <label>Verification Code</label>
                <input type="text" name="code" class="form-control" inputmode="numeric" pattern="[0-9 ]{6,7}" maxlength="7"
                       autocomplete="one-time-code" placeholder="123456" required autofocus
                       style="font-size:22px;letter-spacing:6px;text-align:center;">
            </div>
            <button type="submit" class="btn btn-primary btn-block">Verify &amp; Sign In</button>
        </form>

        <div style="display:flex;justify-content:space-between;margin-top:18px;">
            <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="resend">
                <button type="submit" style="background:none;border:0;padding:0;font-size:13px;color:#6b7280;cursor:pointer;">Resend code</button>
            </form>
            <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="cancel">
                <button type="submit" style="background:none;border:0;padding:0;font-size:13px;color:#6b7280;cursor:pointer;">← Back to login</button>
            </form>
        </div>
        <p class="hint" style="text-align:center;margin-top:16px;">The code expires in 10 minutes. Check your spam folder if it doesn't arrive.</p>
    </div>
</div>
</body>
</html>
