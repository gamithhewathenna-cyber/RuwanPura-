<?php
/**
 * Email-based password reset, shared by admins (admins table) and
 * customers (customers table).
 *
 * - The reset link is only ever emailed, never shown on screen.
 * - The same "if that email exists..." message is shown either way, so the
 *   form can't be used to find out which emails have accounts.
 * - Only a SHA-256 hash of the token is stored, so a leaked database backup
 *   can't be used to reset passwords.
 * - Expiry is computed by MySQL (NOW()), avoiding PHP/MySQL timezone drift.
 */
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/mailer.php';

function password_reset_table($type)
{
    return $type === 'admin' ? 'admins' : 'customers';
}

/* Creates a token and emails the link. Returns true only if the email was
   sent — public pages ignore this and show the same message either way;
   the admin Customers page uses it to report the result. */
function request_password_reset($type, $email)
{
    $email = trim((string) $email);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return false;

    $table = password_reset_table($type);
    $nameCol = $type === 'admin' ? 'name' : 'full_name';
    $stmt = db()->prepare("SELECT id, email, $nameCol AS name FROM $table WHERE email = ? LIMIT 1");
    $stmt->execute([$email]);
    $user = $stmt->fetch();
    if (!$user) return false;

    $token = bin2hex(random_bytes(32));
    db()->prepare("UPDATE $table SET reset_token = ?, reset_expires = DATE_ADD(NOW(), INTERVAL 1 HOUR) WHERE id = ?")
        ->execute([hash('sha256', $token), $user['id']]);

    $path = $type === 'admin' ? 'admin/reset-password.php' : 'account/reset-password.php';
    // SITE_URL (config.php) pins the link to the real domain so a forged Host
    // header can never make the emailed link point somewhere else.
    $link = defined('SITE_URL')
        ? rtrim(SITE_URL, '/') . '/' . $path . '?token=' . $token
        : site_url($path . '?token=' . $token);

    $siteName = setting('site_name', 'Ruwanpura Gems');
    $body = "Hello " . ($user['name'] ?: '') . ",\n\n"
          . "We received a request to reset the password for your $siteName " . ($type === 'admin' ? 'admin ' : '') . "account.\n\n"
          . "Click the link below to choose a new password. The link is valid for 1 hour and can be used once:\n\n"
          . "$link\n\n"
          . "If you did not request this, you can ignore this email — your password will not change.\n\n"
          . "Best regards,\n$siteName";

    return send_mail($user['email'], "Reset your password — $siteName", $body);
}

/* Returns the user row for a valid, unexpired token, or false. */
function find_password_reset_user($type, $token)
{
    $token = (string) $token;
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) return false;
    $table = password_reset_table($type);
    $stmt = db()->prepare("SELECT * FROM $table WHERE reset_token = ? AND reset_expires > NOW() LIMIT 1");
    $stmt->execute([hash('sha256', $token)]);
    return $stmt->fetch();
}

/* Sets the new password and burns the token. Returns an error string or ''. */
function complete_password_reset($type, $userId, $new, $confirm)
{
    if (strlen($new) < 8) return 'Password must be at least 8 characters.';
    if ($new !== $confirm) return 'Passwords do not match.';
    $table = password_reset_table($type);
    db()->prepare("UPDATE $table SET password_hash = ?, reset_token = NULL, reset_expires = NULL WHERE id = ?")
        ->execute([password_hash($new, PASSWORD_DEFAULT), (int) $userId]);
    remember_revoke_all($type === 'admin' ? 'admin' : 'customer', $userId); // sign out remembered browsers
    return '';
}
