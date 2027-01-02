<?php
/**
 * Outgoing email for the whole site.
 *
 * send_mail() delivers through an SMTP mailbox (e.g. no-reply@yourdomain on
 * cPanel) when one is configured in Admin -> Website Settings -> Email
 * Sending, which authenticates the message and keeps it out of spam folders.
 * With no SMTP host saved it falls back to PHP's mail(). No library needed.
 */
require_once __DIR__ . '/functions.php';

/* Last delivery error, for showing in the admin "send test email" result. */
$GLOBALS['mail_transcript'] = [];
$GLOBALS['mail_last_error'] = '';

function mail_last_error()
{
    return $GLOBALS['mail_last_error'];
}

/* SMTP conversation of the last send_mail() call (passwords masked), for the admin test email. */
function mail_transcript()
{
    return implode("\n", $GLOBALS['mail_transcript']);
}

/* True when config.php defines the SMTP account (it then wins over the
   admin Website Settings values, and keeps the password out of the database). */
function smtp_from_config()
{
    return defined('SMTP_HOST') && SMTP_HOST !== '';
}

function mail_settings()
{
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $host = preg_replace('/^www\./i', '', $host);

    if (smtp_from_config()) {
        $user = defined('SMTP_USER') ? SMTP_USER : '';
        return [
            'host'       => SMTP_HOST,
            'port'       => defined('SMTP_PORT') ? (int) SMTP_PORT : 465,
            'secure'     => defined('SMTP_SECURE') ? SMTP_SECURE : 'ssl',
            'user'       => $user,
            'pass'       => defined('SMTP_PASS') ? SMTP_PASS : '',
            'from_email' => (defined('MAIL_FROM_EMAIL') && MAIL_FROM_EMAIL !== '') ? MAIL_FROM_EMAIL : ($user ?: 'no-reply@' . $host),
            'from_name'  => (defined('MAIL_FROM_NAME') && MAIL_FROM_NAME !== '') ? MAIL_FROM_NAME : setting('site_name', 'Ruwanpura Gems'),
        ];
    }

    return [
        'host'       => trim(setting('smtp_host')),
        'port'       => (int) (setting('smtp_port') ?: 465),
        'secure'     => setting('smtp_secure', 'ssl'), // ssl | tls | none
        'user'       => trim(setting('smtp_user')),
        'pass'       => setting('smtp_pass'),
        'from_email' => trim(setting('mail_from_email')) ?: (trim(setting('smtp_user')) ?: 'no-reply@' . $host),
        'from_name'  => trim(setting('mail_from_name')) ?: setting('site_name', 'Ruwanpura Gems'),
    ];
}

/* Everyone who should receive new-order and contact-form notifications:
   the Admin Email plus the "Notification Emails (CC)" list in Website Settings. */
function notification_recipients()
{
    $list = array_merge([setting('admin_email')], preg_split('/[\s,;]+/', (string) setting('notification_emails')));
    $out  = [];
    foreach ($list as $addr) {
        $addr = strtolower(trim($addr));
        if ($addr !== '' && filter_var($addr, FILTER_VALIDATE_EMAIL)) $out[$addr] = $addr;
    }
    return array_values($out);
}

/* Send a notification to every recipient (one email each, so nobody sees the
   others' addresses). Returns true if at least one was delivered. */
function send_notification($subject, $body, array $opts = [])
{
    $any = false;
    foreach (notification_recipients() as $to) {
        $any = send_mail($to, $subject, $body, $opts) || $any;
    }
    return $any;
}

/* Strip CR/LF so user-supplied values can never inject extra headers. */
function mail_clean_header($value)
{
    return trim(str_replace(["\r", "\n"], ' ', (string) $value));
}

function mail_encode_header($value)
{
    $value = mail_clean_header($value);
    return preg_match('/[^\x20-\x7E]/', $value) ? '=?UTF-8?B?' . base64_encode($value) . '?=' : $value;
}

function mail_format_address($email, $name = '')
{
    $email = mail_clean_header($email);
    if ($name === '') return $email;
    $name = mail_clean_header($name);
    $encoded = preg_match('/[^\x20-\x7E]/', $name) ? mail_encode_header($name) : '"' . addcslashes($name, '"\\') . '"';
    return $encoded . ' <' . $email . '>';
}

/**
 * Send a plain-text email.
 * $opts: reply_to (email address), reply_to_name
 * Returns true on success; on failure mail_last_error() says why.
 */
function send_mail($to, $subject, $body, array $opts = [])
{
    $GLOBALS['mail_transcript'] = [];
    $GLOBALS['mail_last_error'] = '';
    $to = mail_clean_header($to);
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        $GLOBALS['mail_last_error'] = 'Invalid recipient address.';
        return false;
    }

    $cfg = mail_settings();
    $GLOBALS['mail_transcript'][] = '# Settings from ' . (smtp_from_config() ? 'config/config.php' : 'Website Settings (database)')
        . ': host=' . ($cfg['host'] ?: '(none - using PHP mail)') . ' port=' . $cfg['port'] . ' secure=' . $cfg['secure']
        . ' user=' . ($cfg['user'] ?: '(none)') . ' password=' . ($cfg['pass'] !== '' ? '(set)' : '(EMPTY)') . ' from=' . $cfg['from_email'];

    // Mail servers (cPanel/Exim) refuse a From address on another domain than the
    // mailbox logging in (e.g. a gmail.com From). Send from the mailbox itself
    // and keep the other address as Reply-To so replies still reach it.
    if ($cfg['host'] !== '' && filter_var($cfg['user'], FILTER_VALIDATE_EMAIL)) {
        $userDom = strtolower(substr(strrchr($cfg['user'], '@'), 1));
        $fromDom = strtolower(substr(strrchr($cfg['from_email'], '@'), 1));
        if ($fromDom !== $userDom) {
            if (empty($opts['reply_to'])) $opts['reply_to'] = $cfg['from_email'];
            $cfg['from_email'] = $cfg['user'];
        }
    }
    $fromDom = substr(strrchr($cfg['from_email'], '@'), 1) ?: 'localhost';
    $GLOBALS['mail_transcript'][] = '# Sending as From: ' . $cfg['from_email'] . ' to: ' . $to
        . (!empty($opts['reply_to']) ? ' (Reply-To: ' . $opts['reply_to'] . ')' : '');

    $headers = [
        'Date'                      => date('r'),
        'From'                      => mail_format_address($cfg['from_email'], $cfg['from_name']),
        'Message-ID'                => '<' . bin2hex(random_bytes(12)) . '@' . $fromDom . '>',
        'MIME-Version'              => '1.0',
        'Content-Type'              => 'text/plain; charset=UTF-8',
        'Content-Transfer-Encoding' => 'base64',
    ];
    if (!empty($opts['reply_to']) && filter_var($opts['reply_to'], FILTER_VALIDATE_EMAIL)) {
        $headers['Reply-To'] = mail_format_address($opts['reply_to'], $opts['reply_to_name'] ?? '');
    }

    $crlfBody    = str_replace("\n", "\r\n", str_replace(["\r\n", "\r"], "\n", (string) $body));
    $encodedBody = rtrim(chunk_split(base64_encode($crlfBody), 76, "\r\n"));

    if ($cfg['host'] === '') {
        // Fallback: the server's own mail() (often lands in spam — configure SMTP)
        $lines = [];
        foreach ($headers as $k => $v) {
            if ($k !== 'Date') $lines[] = "$k: $v";
        }
        $ok = @mail($to, mail_encode_header($subject), $encodedBody, implode("\r\n", $lines), '-f' . $cfg['from_email']);
        $GLOBALS['mail_transcript'][] = '# PHP mail() returned ' . ($ok ? 'true (handed to the server; delivery not confirmed)' : 'false');
        if (!$ok) $GLOBALS['mail_last_error'] = 'PHP mail() failed. Set up SMTP in Website Settings.';
        return $ok;
    }

    $headers = ['To' => $to, 'Subject' => mail_encode_header($subject)] + $headers;
    $message = '';
    foreach ($headers as $k => $v) $message .= "$k: $v\r\n";
    $message .= "\r\n" . $encodedBody;

    try {
        smtp_send($cfg, $to, $message);
        return true;
    } catch (Exception $e) {
        $GLOBALS['mail_last_error'] = $e->getMessage();
        error_log('send_mail to ' . $to . ' failed: ' . $e->getMessage());
        return false;
    }
}

/* Minimal SMTP client: SSL (465), STARTTLS (587) or plain, with AUTH LOGIN. */
function smtp_send(array $cfg, $to, $message)
{
    $secure = in_array($cfg['secure'], ['ssl', 'tls', 'none'], true) ? $cfg['secure'] : 'ssl';
    $remote = ($secure === 'ssl' ? 'ssl://' : 'tcp://') . $cfg['host'] . ':' . $cfg['port'];
    $ctx    = stream_context_create(['ssl' => [
        'verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true,
        'peer_name'   => $cfg['host'], // certificate must match the SMTP host (also for STARTTLS)
    ]]);

    $sock = @stream_socket_client($remote, $errno, $errstr, 20, STREAM_CLIENT_CONNECT, $ctx);
    if (!$sock) {
        throw new Exception("Could not connect to {$cfg['host']}:{$cfg['port']} ($errstr). Check the SMTP host, port and encryption.");
    }
    stream_set_timeout($sock, 20);

    $read = function ($expect) use ($sock) {
        $data = '';
        while (($line = fgets($sock, 515)) !== false) {
            $data .= $line;
            $GLOBALS['mail_transcript'][] = 'S: ' . rtrim($line);
            if (strlen($line) < 4 || $line[3] === ' ') break;
        }
        $code = (int) substr($data, 0, 3);
        if (!in_array($code, (array) $expect, true)) {
            throw new Exception('SMTP server said: ' . trim($data ?: 'no response'));
        }
        return $data;
    };
    $cmd = function ($line, $expect, $mask = false) use ($sock, $read) {
        $GLOBALS['mail_transcript'][] = 'C: ' . ($mask ? '********' : (strlen($line) > 200 ? '(message, ' . strlen($line) . ' bytes)' : $line));
        fwrite($sock, $line . "\r\n");
        return $read($expect);
    };

    try {
        $read(220);
        $helo = preg_replace('/[^a-z0-9.\-]/i', '', $_SERVER['SERVER_NAME'] ?? 'localhost') ?: 'localhost';
        $cmd("EHLO $helo", 250);

        if ($secure === 'tls') {
            $cmd('STARTTLS', 220);
            // Allow modern TLS explicitly (Gmail / Google Workspace need TLS 1.2+)
            $method = STREAM_CRYPTO_METHOD_TLS_CLIENT;
            if (defined('STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT')) $method |= STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT;
            if (defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT')) $method |= STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT;
            if (!stream_socket_enable_crypto($sock, true, $method)) {
                throw new Exception('Could not start TLS encryption with the SMTP server.');
            }
            $cmd("EHLO $helo", 250);
        }

        if ($cfg['user'] !== '') {
            $cmd('AUTH LOGIN', 334);
            $cmd(base64_encode($cfg['user']), 334, true);
            try {
                $cmd(base64_encode($cfg['pass']), 235, true);
            } catch (Exception $e) {
                throw new Exception('Login to the email account failed — check the SMTP username and password. (' . $e->getMessage() . ')');
            }
        }

        $cmd('MAIL FROM:<' . $cfg['from_email'] . '>', 250);
        $cmd('RCPT TO:<' . $to . '>', [250, 251]);
        $cmd('DATA', 354);
        // Base64 body + clean headers never start a line with ".", so no dot-stuffing needed
        $cmd($message . "\r\n.", 250);
        @fwrite($sock, "QUIT\r\n"); // message is accepted at this point; ignore the goodbye
    } finally {
        fclose($sock);
    }
}
