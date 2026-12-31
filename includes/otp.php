<?php
/**
 * Email one-time-passcode (OTP) step for logins — admins and customers.
 *
 * Flow: password is checked first; if OTP is on, a 6-digit code is emailed to
 * the account's registered address and the login is held "pending" in the
 * session until the code is entered. Nothing is written to the database.
 *
 * - Codes are valid for 10 minutes; only a hash is kept in the session.
 * - 5 wrong codes cancel the pending login (password must be entered again).
 * - "Resend code" works once a minute, up to 5 times per login.
 *
 * Switches: Admin -> Website Settings -> Security (otp_admin / otp_customer).
 * Emergency off-switch: define('OTP_DISABLED', true); in config/config.php.
 */
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/mailer.php';

const OTP_TTL          = 600; // seconds a code stays valid
const OTP_MAX_ATTEMPTS = 5;
const OTP_MAX_RESENDS  = 5;
const OTP_RESEND_WAIT  = 60;

function otp_enabled($type)
{
    if (defined('OTP_DISABLED') && OTP_DISABLED) return false;
    return setting($type === 'admin' ? 'otp_admin' : 'otp_customer', '1') === '1';
}

function otp_pending($type)
{
    $p = $_SESSION['otp_pending'][$type] ?? null;
    if (!$p) return null;
    // A pending login older than 30 minutes is abandoned
    if (time() - $p['started'] > 1800) {
        otp_clear($type);
        return null;
    }
    return $p;
}

function otp_clear($type)
{
    unset($_SESSION['otp_pending'][$type]);
}

/* Mask an email for display: g*******a@gmail.com */
function otp_mask_email($email)
{
    [$local, $domain] = array_pad(explode('@', (string) $email, 2), 2, '');
    $len = strlen($local);
    $masked = $len <= 2 ? str_repeat('*', $len) : $local[0] . str_repeat('*', max(1, $len - 2)) . $local[$len - 1];
    return $masked . '@' . $domain;
}

function otp_send_code($type)
{
    $p = &$_SESSION['otp_pending'][$type];
    $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $p['hash']     = hash('sha256', $code . '|' . $p['user_id'] . '|' . session_id());
    $p['expires']  = time() + OTP_TTL;
    $p['attempts'] = 0;
    $p['sent_at']  = time();

    $siteName = setting('site_name', 'Ruwanpura Gems');
    $mins     = (int) (OTP_TTL / 60);
    $body = "Hello " . ($p['name'] ?: '') . ",\n\n"
          . "Your $siteName " . ($type === 'admin' ? 'admin ' : '') . "login verification code is:\n\n"
          . "    $code\n\n"
          . "It expires in $mins minutes. Enter it on the login page to finish signing in.\n\n"
          . "If you did not try to log in, someone may know your password — please change it.\n\n"
          . "Best regards,\n$siteName";

    return send_mail($p['email'], "$code is your login code — $siteName", $body);
}

/* Begin the OTP step after a correct password. $extra is kept with the pending
   login (e.g. where to go afterwards). Returns true if the code was emailed. */
function otp_start($type, $userId, $email, $name, array $extra = [])
{
    session_regenerate_id(true);
    $_SESSION['otp_pending'][$type] = [
        'user_id' => (int) $userId,
        'email'   => $email,
        'name'    => $name,
        'started' => time(),
        'resends' => 0,
        'extra'   => $extra,
    ];
    $ok = otp_send_code($type);
    if (!$ok) otp_clear($type);
    return $ok;
}

/* Returns ['ok' => true, 'user_id' => .., 'extra' => [..]] or ['error' => '..', 'restart' => bool] */
function otp_verify($type, $code)
{
    $p = otp_pending($type);
    if (!$p) return ['error' => 'Your login session expired. Please sign in again.', 'restart' => true];

    if (time() > $p['expires']) {
        return ['error' => 'That code has expired. Use "Resend code" to get a new one.', 'restart' => false];
    }

    $code = preg_replace('/\D/', '', (string) $code);
    $hash = hash('sha256', $code . '|' . $p['user_id'] . '|' . session_id());

    if (strlen($code) !== 6 || !hash_equals($p['hash'], $hash)) {
        $_SESSION['otp_pending'][$type]['attempts']++;
        $left = OTP_MAX_ATTEMPTS - $_SESSION['otp_pending'][$type]['attempts'];
        if ($left <= 0) {
            otp_clear($type);
            return ['error' => 'Too many incorrect codes. Please sign in again.', 'restart' => true];
        }
        return ['error' => "Incorrect code. $left attempt" . ($left === 1 ? '' : 's') . ' left.', 'restart' => false];
    }

    otp_clear($type);
    session_regenerate_id(true);
    return ['ok' => true, 'user_id' => $p['user_id'], 'extra' => $p['extra'] ?? []];
}

/* Returns '' on success or an error message */
function otp_resend($type)
{
    $p = otp_pending($type);
    if (!$p) return 'Your login session expired. Please sign in again.';
    $wait = OTP_RESEND_WAIT - (time() - $p['sent_at']);
    if ($wait > 0) return "Please wait $wait seconds before requesting a new code.";
    if ($p['resends'] >= OTP_MAX_RESENDS) return 'Too many codes requested. Please sign in again later.';

    $_SESSION['otp_pending'][$type]['resends']++;
    return otp_send_code($type) ? '' : 'Could not send the code: ' . mail_last_error();
}
