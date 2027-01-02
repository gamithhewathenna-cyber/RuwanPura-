<?php
/**
 * "Remember me for 30 days" — persistent logins for admins and customers.
 *
 * - Ticking "Remember me" at login stores a random token in a secure,
 *   HttpOnly cookie; the database keeps only a SHA-256 hash of it.
 * - The browser is signed back in automatically until the token expires.
 * - Expiry is ABSOLUTE: 30 days after login the browser is signed out, even
 *   if it was used every day ("auto logout after 30 days").
 * - The secret part is replaced on every use; a reused old secret (sign of
 *   a stolen cookie) signs that user out everywhere.
 * - Logging out, changing/resetting a password or deleting the account
 *   cancels remembered logins.
 *
 * The remember_tokens table is created automatically on first use
 * (same SQL as sql/migration_remember.sql). Nothing else in the database changes.
 */
require_once __DIR__ . '/functions.php';

const REMEMBER_DAYS = 30;

function remember_cookie_name($type)
{
    return $type === 'admin' ? 'rg_remember_admin' : 'rg_remember';
}

function remember_ensure_table()
{
    static $ok = null;
    if ($ok !== null) return $ok;
    if (setting('schema_remember') === '1') return $ok = true;
    try {
        db()->exec("CREATE TABLE IF NOT EXISTS `remember_tokens` (
            `id` INT(11) NOT NULL AUTO_INCREMENT,
            `user_type` VARCHAR(10) NOT NULL,
            `user_id` INT(11) NOT NULL,
            `selector` CHAR(24) NOT NULL,
            `validator_hash` CHAR(64) NOT NULL,
            `expires_at` DATETIME NOT NULL,
            `user_agent` VARCHAR(255) DEFAULT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `selector` (`selector`),
            KEY `user` (`user_type`, `user_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        update_setting('schema_remember', '1');
        return $ok = true;
    } catch (PDOException $e) {
        error_log('remember_ensure_table failed: ' . $e->getMessage() . ' — run sql/migration_remember.sql');
        return $ok = false;
    }
}

function remember_set_cookie($type, $value, $expiresTs)
{
    if (headers_sent()) return;
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['SERVER_PORT'] ?? 80) == 443);
    setcookie(remember_cookie_name($type), $value, [
        'expires'  => $expiresTs,
        'path'     => BASE_URL,
        'secure'   => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    if ($expiresTs > time()) $_COOKIE[remember_cookie_name($type)] = $value;
    else unset($_COOKIE[remember_cookie_name($type)]);
}

/* Call right after a successful login when "Remember me" was ticked. */
function remember_issue($type, $userId)
{
    if (!remember_ensure_table()) return false;

    // Tidy up: expired tokens, and keep at most 10 remembered browsers per user
    db()->exec("DELETE FROM remember_tokens WHERE expires_at < NOW()");

    $selector  = bin2hex(random_bytes(12));
    $validator = bin2hex(random_bytes(32));
    db()->prepare("INSERT INTO remember_tokens (user_type, user_id, selector, validator_hash, expires_at, user_agent)
                   VALUES (?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL " . REMEMBER_DAYS . " DAY), ?)")
        ->execute([$type, (int) $userId, $selector, hash('sha256', $validator), substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255)]);

    $old = db()->prepare("SELECT id FROM remember_tokens WHERE user_type = ? AND user_id = ? ORDER BY id DESC LIMIT 18446744073709551615 OFFSET 10");
    $old->execute([$type, (int) $userId]);
    $ids = array_map('intval', $old->fetchAll(PDO::FETCH_COLUMN));
    if ($ids) db()->exec("DELETE FROM remember_tokens WHERE id IN (" . implode(',', $ids) . ")");

    remember_set_cookie($type, $selector . ':' . $validator, time() + REMEMBER_DAYS * 86400);
    return true;
}

/* Sign a returning browser back in from its cookie. Returns the user row or null. */
function remember_restore($type)
{
    $raw = $_COOKIE[remember_cookie_name($type)] ?? '';
    if (!preg_match('/^([a-f0-9]{24}):([a-f0-9]{64})$/', $raw, $m)) {
        if ($raw !== '') remember_set_cookie($type, '', time() - 3600);
        return null;
    }
    if (!remember_ensure_table()) return null;

    $stmt = db()->prepare("SELECT *, UNIX_TIMESTAMP(expires_at) AS expires_ts FROM remember_tokens
                           WHERE selector = ? AND user_type = ? AND expires_at > NOW() LIMIT 1");
    $stmt->execute([$m[1], $type]);
    $tok = $stmt->fetch();

    if (!$tok) { // unknown or expired (30 days are up)
        remember_set_cookie($type, '', time() - 3600);
        return null;
    }
    if (!hash_equals($tok['validator_hash'], hash('sha256', $m[2]))) {
        // Right selector, wrong secret: an old copy of the cookie was replayed — treat as theft
        remember_revoke_all($type, $tok['user_id']);
        remember_set_cookie($type, '', time() - 3600);
        return null;
    }

    $table = $type === 'admin' ? 'admins' : 'customers';
    $u = db()->prepare("SELECT * FROM $table WHERE id = ? LIMIT 1");
    $u->execute([(int) $tok['user_id']]);
    $user = $u->fetch();
    if (!$user) {
        remember_revoke_all($type, $tok['user_id']);
        remember_set_cookie($type, '', time() - 3600);
        return null;
    }

    // Replace the secret (same absolute expiry)
    $validator = bin2hex(random_bytes(32));
    db()->prepare("UPDATE remember_tokens SET validator_hash = ? WHERE id = ?")->execute([hash('sha256', $validator), $tok['id']]);
    remember_set_cookie($type, $m[1] . ':' . $validator, (int) $tok['expires_ts']);

    session_regenerate_id(true);
    if ($type === 'admin') {
        $_SESSION['admin_id']    = $user['id'];
        $_SESSION['admin_name']  = $user['name'];
        $_SESSION['admin_email'] = $user['email'];
        $_SESSION['admin_role']  = $user['role'] ?? 'admin';
    } else {
        $_SESSION['customer_id']    = $user['id'];
        $_SESSION['customer_name']  = $user['full_name'];
        $_SESSION['customer_email'] = $user['email'];
    }
    return $user;
}

/* Forget this browser (logout). */
function remember_forget($type)
{
    $raw = $_COOKIE[remember_cookie_name($type)] ?? '';
    if (preg_match('/^([a-f0-9]{24}):/', $raw, $m) && remember_ensure_table()) {
        db()->prepare("DELETE FROM remember_tokens WHERE selector = ? AND user_type = ?")->execute([$m[1], $type]);
    }
    remember_set_cookie($type, '', time() - 3600);
}

/* Sign a user out of every remembered browser (password change/reset, deletion). */
function remember_revoke_all($type, $userId)
{
    if (!remember_ensure_table()) return;
    db()->prepare("DELETE FROM remember_tokens WHERE user_type = ? AND user_id = ?")->execute([$type, (int) $userId]);
}

/* A user changed their own password while signed in: sign out every other
   remembered browser, but keep remembering this one if it was remembered. */
function remember_after_own_password_change($type, $userId)
{
    $hadCookie = !empty($_COOKIE[remember_cookie_name($type)]);
    remember_revoke_all($type, $userId);
    if ($hadCookie) remember_issue($type, $userId);
}

/* Runs on every page load (from functions.php): restore remembered logins. */
function remember_bootstrap()
{
    if (PHP_SAPI === 'cli') return;
    try {
        if (empty($_SESSION['admin_id']) && !empty($_COOKIE[remember_cookie_name('admin')])) {
            remember_restore('admin');
        }
        if (empty($_SESSION['customer_id']) && !empty($_COOKIE[remember_cookie_name('customer')])) {
            remember_restore('customer');
        }
    } catch (Exception $e) {
        error_log('remember_bootstrap: ' . $e->getMessage()); // never break a page over this
    }
}
