<?php
/**
 * TEMPORARY emergency admin password reset.
 *
 * Only works while config/config.php defines ADMIN_RESET_KEY (config.php is
 * gitignored and lives only on the server, so the key is never public).
 * Remove that line from config.php — or delete this file — once you can log
 * in again; without the key this page returns 404.
 */
require_once __DIR__ . '/../includes/functions.php';

if (!defined('ADMIN_RESET_KEY') || strlen((string) ADMIN_RESET_KEY) < 20) {
    http_response_code(404);
    exit('Not found');
}

header('X-Robots-Tag: noindex, nofollow');

$error   = '';
$success = '';
$admins  = null; // admin emails, shown only after a correct key

$_SESSION['emergency_reset_fails'] = $_SESSION['emergency_reset_fails'] ?? 0;
$locked = $_SESSION['emergency_reset_fails'] >= 5;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$locked) {
    if (!verify_csrf()) {
        $error = 'Session expired. Please try again.';
    } elseif (!hash_equals((string) ADMIN_RESET_KEY, (string) ($_POST['reset_key'] ?? ''))) {
        $_SESSION['emergency_reset_fails']++;
        $locked = $_SESSION['emergency_reset_fails'] >= 5;
        $error  = 'Incorrect reset key.';
    } else {
        $email   = trim($_POST['email'] ?? '');
        $new     = $_POST['new_password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        $stmt = db()->prepare("SELECT id FROM admins WHERE email = ? LIMIT 1");
        $stmt->execute([$email]);
        $adminId = $stmt->fetchColumn();

        if (!$adminId) {
            $error  = 'No admin account uses that email. Existing admin emails are listed below.';
            $admins = db()->query("SELECT name, email FROM admins ORDER BY id")->fetchAll();
        } elseif (strlen($new) < 8) {
            $error = 'Password must be at least 8 characters.';
        } elseif ($new !== $confirm) {
            $error = 'Passwords do not match.';
        } else {
            db()->prepare("UPDATE admins SET password_hash = ?, reset_token = NULL, reset_expires = NULL WHERE id = ?")
                ->execute([password_hash($new, PASSWORD_DEFAULT), $adminId]);
            $_SESSION['emergency_reset_fails'] = 0;
            $success = 'Password changed. You can now log in with your new password.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Emergency Password Reset — Admin</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/admin.css">
</head>
<body>
<div class="login-wrap">
    <div class="login-card">
        <h1>Emergency Reset</h1>
        <p class="sub">Temporary admin password reset</p>

        <?php if ($success): ?>
            <div class="flash success"><?= e($success) ?></div>
            <p style="text-align:center;margin-top:18px;">
                <a href="<?= BASE_URL ?>admin/login.php" class="btn btn-primary btn-block">Go to login</a>
            </p>
            <p style="font-size:12px;color:#6b7280;margin-top:14px;">
                Now remove the <code>ADMIN_RESET_KEY</code> line from config/config.php on the server to switch this page off.
            </p>
        <?php elseif ($locked): ?>
            <div class="flash error">Too many incorrect attempts. Close the browser and try again later.</div>
        <?php else: ?>
            <?php if ($error): ?>
                <div class="flash error"><?= e($error) ?></div>
            <?php endif; ?>

            <?php if ($admins): ?>
                <div class="flash success" style="font-size:13px;">
                    <?php foreach ($admins as $a): ?>
                        <div><?= e($a['name']) ?> — <strong><?= e($a['email']) ?></strong></div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <form method="post" autocomplete="off">
                <?= csrf_field() ?>
                <div class="form-group">
                    <label>Reset Key</label>
                    <input type="password" name="reset_key" class="form-control" required autofocus>
                </div>
                <div class="form-group">
                    <label>Admin Email</label>
                    <input type="email" name="email" class="form-control" value="<?= e($_POST['email'] ?? '') ?>" required>
                </div>
                <div class="form-group">
                    <label>New Password (min 8 characters)</label>
                    <input type="password" name="new_password" class="form-control" required minlength="8">
                </div>
                <div class="form-group">
                    <label>Confirm New Password</label>
                    <input type="password" name="confirm_password" class="form-control" required minlength="8">
                </div>
                <button type="submit" class="btn btn-primary btn-block">Set New Password</button>
            </form>
        <?php endif; ?>

        <p style="text-align:center;margin-top:18px;">
            <a href="<?= BASE_URL ?>admin/login.php" style="font-size:13px;color:#6b7280;">← Back to login</a>
        </p>
    </div>
</div>
</body>
</html>
