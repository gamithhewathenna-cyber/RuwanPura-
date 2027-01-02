<?php
$page_title = 'Website Settings';
require_once __DIR__ . '/auth.php';
require_admin();
require_once __DIR__ . '/form-helpers.php';
require_role('settings');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'test_email') {
    if (verify_csrf()) {
        require_once __DIR__ . '/../includes/mailer.php';
        $testTo = trim($_POST['test_to'] ?? '') ?: ($_SESSION['admin_email'] ?? '');
        $ok = send_mail($testTo, 'Test email — ' . setting('site_name', 'Ruwanpura Gems'),
            "This is a test email from your website.\n\nIf you are reading this, email sending works — password resets, order emails and contact form messages will be delivered.");
        set_flash($ok ? 'success' : 'error', $ok
            ? "Test email sent to $testTo. Check the inbox (and the spam folder)."
            : 'Test email failed: ' . mail_last_error());
        $_SESSION['mail_test_log'] = mail_transcript();
    }
    header('Location: ' . $_SERVER['PHP_SELF'] . '#email');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (verify_csrf()) {
        // Email sending (SMTP) — the password is only replaced when a new one is typed
        update_setting('smtp_host', trim($_POST['smtp_host'] ?? ''));
        update_setting('smtp_port', (string) (int) ($_POST['smtp_port'] ?? 465));
        update_setting('smtp_secure', in_array($_POST['smtp_secure'] ?? '', ['ssl', 'tls', 'none'], true) ? $_POST['smtp_secure'] : 'ssl');
        update_setting('smtp_user', trim($_POST['smtp_user'] ?? ''));
        if (($_POST['smtp_pass'] ?? '') !== '') {
            update_setting('smtp_pass', $_POST['smtp_pass']);
        }
        $fromEmail = trim($_POST['mail_from_email'] ?? '');
        update_setting('mail_from_email', filter_var($fromEmail, FILTER_VALIDATE_EMAIL) ? $fromEmail : '');
        update_setting('mail_from_name', trim($_POST['mail_from_name'] ?? ''));

        // Site name
        update_setting('site_name', trim($_POST['site_name'] ?? 'Ruwanpura Gems'));

        // Theme colours
        update_setting('theme_primary', trim($_POST['theme_primary'] ?? '#c99a5b'));
        update_setting('theme_dark', trim($_POST['theme_dark'] ?? '#0d0d0d'));

        // Admin email (contact) — also updates the logged-in admin's login email
        $newEmail = trim($_POST['admin_email'] ?? '');
        if ($newEmail && filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
            update_setting('admin_email', $newEmail);
        }

        // Extra notification recipients — keep only valid addresses, one per line
        $ccValid = [];
        $ccBad   = [];
        foreach (preg_split('/[\s,;]+/', (string) ($_POST['notification_emails'] ?? '')) as $addr) {
            $addr = trim($addr);
            if ($addr === '') continue;
            if (filter_var($addr, FILTER_VALIDATE_EMAIL)) $ccValid[strtolower($addr)] = $addr;
            else $ccBad[] = $addr;
        }
        update_setting('notification_emails', implode("\n", $ccValid));

        // Logo upload
        $oldLogo = setting('site_logo');
        $newLogo = handle_upload('site_logo', $oldLogo);
        if ($newLogo !== $oldLogo) {
            update_setting('site_logo', $newLogo);
        }

        // White / light logo upload (for dark backgrounds)
        $oldLogoWhite = setting('site_logo_white');
        $newLogoWhite = handle_upload('site_logo_white', $oldLogoWhite);
        if ($newLogoWhite !== $oldLogoWhite) {
            update_setting('site_logo_white', $newLogoWhite);
        }

        // Maintenance mode
        update_setting('maintenance_mode', isset($_POST['maintenance_mode']) ? '1' : '0');
        update_setting('maintenance_message', trim($_POST['maintenance_message'] ?? ''));
        update_setting('launch_mode', isset($_POST['launch_mode']) ? '1' : '0');

        // Search engine indexing
        update_setting('noindex_site', isset($_POST['noindex_site']) ? '1' : '0');

        // Login verification (email OTP)
        update_setting('otp_admin', isset($_POST['otp_admin']) ? '1' : '0');
        update_setting('otp_customer', isset($_POST['otp_customer']) ? '1' : '0');

        // CAPTCHA on public and login forms
        update_setting('captcha_enabled', isset($_POST['captcha_enabled']) ? '1' : '0');

        if ($ccBad) {
            set_flash('error', 'Settings saved, but these notification emails were not valid and were removed: ' . implode(', ', $ccBad));
        } else {
            set_flash('success', 'Settings saved successfully.');
        }
    }
    $tab = preg_replace('/[^a-z]/', '', (string) ($_POST['active_tab'] ?? ''));
    header('Location: ' . $_SERVER['PHP_SELF'] . ($tab !== '' ? '#' . $tab : ''));
    exit;
}

require_once __DIR__ . '/layout-top.php';

$settingsTabs = [
    'branding'      => 'Branding',
    'notifications' => 'Notifications',
    'email'         => 'Email Sending',
    'maintenance'   => 'Maintenance',
    'seo'           => 'Search Engines',
    'security'      => 'Security',
];
?>

<div class="home-tabs settings-tabs">
    <?php foreach ($settingsTabs as $tabKey => $tabLabel): ?>
        <a href="#<?= $tabKey ?>" class="home-tab" data-tab="<?= $tabKey ?>"><?= e($tabLabel) ?></a>
    <?php endforeach; ?>
</div>

<form method="post" enctype="multipart/form-data" id="settings-form">
    <?= csrf_field() ?>
    <input type="hidden" name="active_tab" value="branding">

    <div class="card" data-panel="branding">
        <h2>Branding</h2>
        <p class="card-sub">Your website logo and name.</p>

        <div class="form-group">
            <label>Website Logo <span class="hint">(PNG or SVG recommended, transparent background, ~400 × 120px)</span></label>
            <div class="img-field">
                <div class="img-preview" id="logoPrev" style="background:#1b1e27;">
                    <?php if (setting('site_logo')): ?>
                        <img src="<?= UPLOAD_URL . e(setting('site_logo')) ?>">
                    <?php else: ?>
                        <img src="<?= logo_url() ?>">
                    <?php endif; ?>
                </div>
                <div class="upload-btn-wrap">
                    <button type="button" class="btn btn-sm">Choose Logo</button>
                    <input type="file" name="site_logo" accept="image/*" data-preview="logoPrev">
                </div>
            </div>
        </div>

        <div class="form-group">
            <label>White Logo <span class="hint">(used on dark backgrounds, e.g. the footer, ~400 × 120px)</span></label>
            <div class="img-field">
                <div class="img-preview" id="logoWhitePrev" style="background:#1b1e27;">
                    <?php if (setting('site_logo_white')): ?>
                        <img src="<?= UPLOAD_URL . e(setting('site_logo_white')) ?>">
                    <?php else: ?>
                        <img src="<?= logo_white_url() ?>">
                    <?php endif; ?>
                </div>
                <div class="upload-btn-wrap">
                    <button type="button" class="btn btn-sm">Choose White Logo</button>
                    <input type="file" name="site_logo_white" accept="image/*" data-preview="logoWhitePrev">
                </div>
            </div>
        </div>

        <div class="form-group">
            <label>Website Name</label>
            <input type="text" name="site_name" class="form-control" value="<?= e(setting('site_name','Ruwanpura Gems')) ?>">
        </div>
    </div>

    <div class="card" data-panel="branding">
        <h2>Colour Theme</h2>
        <p class="card-sub">These colours are applied across the website automatically.</p>

        <div class="form-row">
            <div class="form-group">
                <label>Primary / Gold Accent</label>
                <div class="color-input-row">
                    <input type="color" id="primaryColor" value="<?= e(setting('theme_primary','#c99a5b')) ?>"
                           oninput="document.getElementById('primaryText').value=this.value">
                    <input type="text" id="primaryText" name="theme_primary" class="form-control"
                           value="<?= e(setting('theme_primary','#c99a5b')) ?>"
                           oninput="document.getElementById('primaryColor').value=this.value">
                </div>
            </div>
            <div class="form-group">
                <label>Dark / Base Colour</label>
                <div class="color-input-row">
                    <input type="color" id="darkColor" value="<?= e(setting('theme_dark','#0d0d0d')) ?>"
                           oninput="document.getElementById('darkText').value=this.value">
                    <input type="text" id="darkText" name="theme_dark" class="form-control"
                           value="<?= e(setting('theme_dark','#0d0d0d')) ?>"
                           oninput="document.getElementById('darkColor').value=this.value">
                </div>
            </div>
        </div>
    </div>

    <div class="card" data-panel="notifications">
        <h2>Contact / Admin Email</h2>
        <p class="card-sub">The main administrative email address for the website.</p>
        <div class="form-group">
            <label>Admin Email Address</label>
            <input type="email" name="admin_email" class="form-control" value="<?= e(setting('admin_email')) ?>">
        </div>
        <div class="form-group">
            <label>Notification Emails (CC) <span class="hint">(optional — one per line, or separated by commas)</span></label>
            <textarea name="notification_emails" class="form-control" rows="3" placeholder="sales@ruwanpuragems.com&#10;owner@gmail.com"><?= e(setting('notification_emails')) ?></textarea>
            <p class="hint" style="margin-top:6px;">New orders and contact form messages are emailed to the Admin Email <strong>and</strong> every address listed here.</p>
        </div>
    </div>

    <div class="card" id="email-sending" data-panel="email">
        <h2>Email Sending (SMTP)</h2>
        <p class="card-sub">
            Used for password resets, order emails and contact form messages. Create a mailbox in
            cPanel → <strong>Email Accounts</strong> (e.g. <code>no-reply@ruwanpuragems.com</code>) and enter its details here.
            Leave the host empty to use the server's basic mail function instead (often lands in spam).
        </p>
        <?php require_once __DIR__ . '/../includes/mailer.php'; if (smtp_from_config()): $mcfg = mail_settings(); ?>
            <div class="flash success">
                Email is configured in config/config.php — sending as <strong><?= e($mcfg['from_email']) ?></strong>
                via <?= e($mcfg['host']) ?>:<?= (int) $mcfg['port'] ?>. The fields below are ignored while that is set.
            </div>
        <?php endif; ?>

        <div class="form-group">
            <label>SMTP Host <span class="hint">(cPanel: usually mail.yourdomain.com)</span></label>
            <input type="text" name="smtp_host" class="form-control" value="<?= e(setting('smtp_host')) ?>" placeholder="mail.ruwanpuragems.com">
        </div>
        <div class="form-group">
            <label>Encryption &amp; Port</label>
            <div style="display:flex;gap:10px;">
                <select name="smtp_secure" class="form-control" style="flex:1;">
                    <?php foreach (['ssl' => 'SSL (port 465) — recommended', 'tls' => 'STARTTLS (port 587)', 'none' => 'None (not recommended)'] as $val => $lbl): ?>
                        <option value="<?= $val ?>" <?= setting('smtp_secure', 'ssl') === $val ? 'selected' : '' ?>><?= $lbl ?></option>
                    <?php endforeach; ?>
                </select>
                <input type="number" name="smtp_port" class="form-control" style="width:110px;" value="<?= e(setting('smtp_port') ?: '465') ?>">
            </div>
        </div>
        <div class="form-group">
            <label>SMTP Username <span class="hint">(the full email address of the mailbox)</span></label>
            <input type="text" name="smtp_user" class="form-control" value="<?= e(setting('smtp_user')) ?>" autocomplete="off">
        </div>
        <div class="form-group">
            <label>SMTP Password <span class="hint"><?= setting('smtp_pass') !== '' ? '(saved — leave blank to keep it)' : '(the mailbox password)' ?></span></label>
            <input type="password" name="smtp_pass" class="form-control" value="" autocomplete="new-password">
        </div>
        <div class="form-group">
            <label>"From" Email <span class="hint">(leave blank to use the SMTP username)</span></label>
            <input type="email" name="mail_from_email" class="form-control" value="<?= e(setting('mail_from_email')) ?>">
        </div>
        <div class="form-group">
            <label>"From" Name <span class="hint">(leave blank to use the website name)</span></label>
            <input type="text" name="mail_from_name" class="form-control" value="<?= e(setting('mail_from_name')) ?>">
        </div>
        <p class="hint">Save the settings first, then use <strong>Send Test Email</strong> at the bottom of this page.</p>
    </div>

    <div class="card" data-panel="maintenance">
        <h2>Maintenance Mode</h2>
        <p class="card-sub">Temporarily take the public website offline while you make changes. Logged-in admins can still browse the site normally.</p>

        <div class="form-group">
            <label class="switch-label">
                <input type="checkbox" name="maintenance_mode" value="1" <?= setting('maintenance_mode') === '1' ? 'checked' : '' ?>>
                Enable maintenance mode
            </label>
        </div>

        <div class="form-group">
            <label>Message shown to visitors</label>
            <textarea name="maintenance_message" class="form-control" rows="3"><?= e(setting('maintenance_message', "We're currently performing scheduled maintenance. Please check back soon.")) ?></textarea>
        </div>

        <hr style="border:0;border-top:1px solid #e5e7eb;margin:22px 0;">

        <div class="form-group">
            <label class="switch-label">
                <input type="checkbox" name="launch_mode" value="1" <?= setting('launch_mode') === '1' ? 'checked' : '' ?>>
                Website Launch Mode
            </label>
            <p class="hint" style="margin-top:8px;">
                For the launch event. Turn this on (with maintenance mode on) and save, then open the launch page on the event screen.
                Pressing <strong>Launch Website</strong> there turns maintenance mode off, so the website becomes public, and plays the gemstone unveiling.
                Use <strong>Rehearse</strong> on that page to practise without changing anything.
            </p>
            <?php if (setting('launch_mode') === '1'): ?>
                <a href="<?= BASE_URL ?>admin/launch.php" target="_blank" rel="noopener" class="btn btn-primary" style="margin-top:10px;display:inline-block;">Open Launch Page</a>
            <?php endif; ?>
        </div>
    </div>

    <div class="card" data-panel="seo">
        <h2>Search Engine Visibility</h2>
        <p class="card-sub">Control whether Google and other search engines are allowed to index this website.</p>

        <div class="form-group">
            <label class="switch-label">
                <input type="checkbox" name="noindex_site" value="1" <?= setting('noindex_site') === '1' ? 'checked' : '' ?>>
                Hide this website from search engines (noindex)
            </label>
            <p class="hint" style="margin-top:8px;">Turn this <strong>off</strong> once the site is ready to go live and you want it to appear in Google search results.</p>
        </div>
    </div>

    <div class="card" data-panel="security">
        <h2>Login Verification (Email OTP)</h2>
        <p class="card-sub">After entering the correct password, the person must also enter a 6-digit code emailed to their registered address. The code expires in 10 minutes.</p>

        <?php if (defined('OTP_DISABLED') && OTP_DISABLED): ?>
            <div class="flash error">OTP is switched off by <code>OTP_DISABLED</code> in config/config.php — the options below have no effect until that line is removed.</div>
        <?php endif; ?>

        <div class="form-group">
            <label class="switch-label">
                <input type="checkbox" name="otp_admin" value="1" <?= setting('otp_admin', '1') === '1' ? 'checked' : '' ?>>
                Require an email code for <strong>&nbsp;admin&nbsp;</strong> logins
            </label>
        </div>
        <div class="form-group">
            <label class="switch-label">
                <input type="checkbox" name="otp_customer" value="1" <?= setting('otp_customer', '1') === '1' ? 'checked' : '' ?>>
                Require an email code for <strong>&nbsp;customer&nbsp;</strong> logins
            </label>
        </div>
        <p class="hint">
            Make sure <strong>Send Test Email</strong> (Email Sending tab) works before relying on this — no email means no code.
            If you are ever locked out, add <code>define('OTP_DISABLED', true);</code> to config/config.php through cPanel File Manager to sign in with the password only.
        </p>
    </div>

    <div class="card" data-panel="security">
        <h2>Spam Protection (CAPTCHA)</h2>
        <p class="card-sub">
            Protects the contact form, customer login, registration and forgot-password forms (also at checkout),
            and the admin login and forgot-password forms. Every form also gets an invisible bot trap and a minimum fill-in time.
        </p>
        <?php require_once __DIR__ . '/../includes/captcha.php'; ?>
        <?php if (defined('CAPTCHA_DISABLED') && CAPTCHA_DISABLED): ?>
            <div class="flash error">CAPTCHA is switched off by <code>CAPTCHA_DISABLED</code> in config/config.php.</div>
        <?php endif; ?>
        <div class="form-group">
            <label class="switch-label">
                <input type="checkbox" name="captcha_enabled" value="1" <?= setting('captcha_enabled', '1') === '1' ? 'checked' : '' ?>>
                Require a security check on public and login forms
            </label>
        </div>
        <p class="hint">
            Currently using:
            <strong>
                <?php if (captcha_uses_turnstile()): ?>Cloudflare Turnstile
                <?php elseif (captcha_has_gd()): ?>built-in image code
                <?php else: ?>built-in simple sum (this server has no GD image library)
                <?php endif; ?>
            </strong>.
            To use Cloudflare Turnstile (the "verify you are human" checkbox), create a free widget at dash.cloudflare.com → Turnstile and add
            <code>TURNSTILE_SITE_KEY</code> and <code>TURNSTILE_SECRET_KEY</code> to config/config.php.
        </p>
    </div>

    <button type="submit" class="btn btn-primary">Save All Settings</button>
</form>

<form method="post" class="card" id="test-email" data-panel="email" style="margin-top:24px;">
    <?= csrf_field() ?>
    <input type="hidden" name="active_tab" value="email">
    <input type="hidden" name="action" value="test_email">
    <h2>Send Test Email</h2>
    <p class="card-sub">Checks the saved email settings by sending a test message.</p>
    <div class="form-group">
        <label>Send to</label>
        <input type="email" name="test_to" class="form-control" value="<?= e($_SESSION['admin_email'] ?? '') ?>" required>
    </div>
    <button type="submit" class="btn">Send Test Email</button>

    <?php if (!empty($_SESSION['mail_test_log'])): ?>
        <div class="form-group" style="margin-top:18px;">
            <label>Last test — connection log <span class="hint">(passwords hidden)</span></label>
            <pre style="background:#0f172a;color:#e2e8f0;padding:14px;border-radius:8px;font-size:12px;line-height:1.5;white-space:pre-wrap;word-break:break-all;max-height:360px;overflow:auto;"><?= e($_SESSION['mail_test_log']) ?></pre>
        </div>
        <?php unset($_SESSION['mail_test_log']); ?>
    <?php endif; ?>
</form>

<script>
/* Settings tabs: one form, sections shown per tab. "Save All Settings" still
   saves every tab; the open tab is remembered across the save via the URL hash. */
(function () {
    var tabs   = document.querySelectorAll('.settings-tabs .home-tab');
    var panels = document.querySelectorAll('[data-panel]');
    var keys   = Array.prototype.map.call(tabs, function (t) { return t.dataset.tab; });

    function show(key) {
        if (keys.indexOf(key) === -1) key = keys[0];
        tabs.forEach(function (t) { t.classList.toggle('active', t.dataset.tab === key); });
        panels.forEach(function (p) { p.style.display = p.dataset.panel === key ? '' : 'none'; });
        document.querySelectorAll('input[name="active_tab"]').forEach(function (i) {
            if (i.closest('#settings-form')) i.value = key;
        });
        if (history.replaceState) history.replaceState(null, '', '#' + key);
    }

    tabs.forEach(function (t) {
        t.addEventListener('click', function (e) { e.preventDefault(); show(t.dataset.tab); });
    });

    // If the browser blocks saving because a field on a hidden tab is invalid,
    // jump to that tab so the problem is visible.
    document.getElementById('settings-form').addEventListener('invalid', function (e) {
        var panel = e.target.closest('[data-panel]');
        if (panel && panel.style.display === 'none') show(panel.dataset.panel);
    }, true);

    show(location.hash.replace('#', ''));
})();
</script>

<?php require_once __DIR__ . '/layout-bottom.php'; ?>
