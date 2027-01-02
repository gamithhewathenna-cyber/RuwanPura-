<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/customer-auth.php';
require_once __DIR__ . '/../includes/otp.php';
maybe_show_maintenance_page();

if (!empty($_SESSION['customer_id'])) {
    header('Location: ' . BASE_URL . 'account/index.php');
    exit;
}
if (!otp_pending('customer')) {
    header('Location: ' . BASE_URL . 'account/login.php');
    exit;
}

/* Only follow a return address on this site (account area or checkout) */
function otp_safe_return($url)
{
    $url = (string) $url;
    $allowed = [BASE_URL . 'account/index.php', BASE_URL . 'checkout.php'];
    return in_array($url, $allowed, true) ? $url : BASE_URL . 'account/index.php';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (verify_csrf()) {
        if (($_POST['action'] ?? '') === 'resend') {
            $err = otp_resend('customer');
            set_flash($err ? 'error' : 'success', $err ?: 'A new code has been sent to your email.');
        } elseif (($_POST['action'] ?? '') === 'cancel') {
            otp_clear('customer');
            header('Location: ' . BASE_URL . 'account/login.php');
            exit;
        } else {
            $res = otp_verify('customer', $_POST['code'] ?? '');
            if (!empty($res['ok']) && login_customer_session($res['user_id'])) {
                if (!empty($res['extra']['remember'])) remember_issue('customer', $res['user_id']);
                set_flash('success', 'Welcome back, ' . $_SESSION['customer_name'] . '.');
                header('Location: ' . otp_safe_return($res['extra']['return'] ?? ''));
                exit;
            }
            set_flash('error', $res['error'] ?? 'Could not sign you in. Please try again.');
            if (!empty($res['restart'])) {
                header('Location: ' . BASE_URL . 'account/login.php');
                exit;
            }
        }
    }
    header('Location: ' . BASE_URL . 'account/login-verify.php');
    exit;
}

$pending = otp_pending('customer');
$flash   = get_flash();

$pageTitle = 'Verify Login';
include __DIR__ . '/../includes/header.php';
?>

<section class="cart-page">
    <div class="container">
        <h1 class="cart-page-title">Check Your Email</h1>

        <div class="account-card" style="max-width:480px;">
            <?php if ($flash): ?>
                <div class="flash <?= e($flash['type']) ?>" style="margin-bottom:16px;"><?= e($flash['msg']) ?></div>
            <?php endif; ?>

            <p style="font-size:14px;color:var(--muted);margin-bottom:18px;">
                For your security, we sent a 6-digit verification code to
                <strong><?= e(otp_mask_email($pending['email'])) ?></strong>. Enter it below to finish signing in.
            </p>

            <form method="post" class="contact-form" autocomplete="off">
                <?= csrf_field() ?>
                <div class="form-field">
                    <label>Verification Code</label>
                    <input type="text" name="code" inputmode="numeric" pattern="[0-9 ]{6,7}" maxlength="7"
                           autocomplete="one-time-code" placeholder="123456" required autofocus
                           style="font-size:22px;letter-spacing:6px;text-align:center;">
                </div>
                <button type="submit" class="btn-dark" style="width:100%;">Verify &amp; Sign In</button>
            </form>

            <div style="display:flex;justify-content:space-between;margin-top:18px;font-size:13.5px;">
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="resend">
                    <button type="submit" style="background:none;border:0;padding:0;color:var(--gold);cursor:pointer;font:inherit;">Resend code</button>
                </form>
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="cancel">
                    <button type="submit" style="background:none;border:0;padding:0;color:var(--muted);cursor:pointer;font:inherit;">← Back to login</button>
                </form>
            </div>
            <p style="margin-top:14px;font-size:12.5px;color:var(--muted);">The code expires in 10 minutes. Can't find it? Check your spam folder.</p>
        </div>
    </div>
</section>

<?php include __DIR__ . '/../includes/footer.php'; ?>
