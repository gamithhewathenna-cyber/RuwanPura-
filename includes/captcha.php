<?php
/**
 * CAPTCHA for public / login forms.
 *
 * Every protected form gets three layers:
 *   1. a hidden "honeypot" field people never see but bots fill in,
 *   2. a minimum fill-in time (bots submit instantly),
 *   3. a challenge:
 *      - Cloudflare Turnstile when TURNSTILE_SITE_KEY + TURNSTILE_SECRET_KEY are
 *        defined in config/config.php (free; https://dash.cloudflare.com -> Turnstile),
 *      - otherwise a built-in image code (drawn by captcha-image.php with GD),
 *      - or a simple sum if the server has no GD image library.
 *
 * Usage:  echo captcha_field('contact');            // inside the <form>
 *         if ($err = captcha_verify('contact')) ... // on POST; '' means passed
 *
 * Switch: Website Settings -> Security. Emergency off: define('CAPTCHA_DISABLED', true);
 */
require_once __DIR__ . '/functions.php';

const CAPTCHA_MIN_SECONDS = 2;    // faster than this = automated
const CAPTCHA_TTL         = 1800; // a challenge expires after 30 minutes
const CAPTCHA_ALPHABET    = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789'; // no 0/O, 1/I/L

function captcha_enabled()
{
    if (defined('CAPTCHA_DISABLED') && CAPTCHA_DISABLED) return false;
    return setting('captcha_enabled', '1') === '1';
}

function captcha_uses_turnstile()
{
    return defined('TURNSTILE_SITE_KEY') && TURNSTILE_SITE_KEY !== ''
        && defined('TURNSTILE_SECRET_KEY') && TURNSTILE_SECRET_KEY !== '';
}

function captcha_has_gd()
{
    return function_exists('imagecreatetruecolor') && function_exists('imagepng');
}

function captcha_form_key($form)
{
    return preg_replace('/[^a-z0-9_]/', '', strtolower((string) $form)) ?: 'form';
}

/* Create a fresh challenge for a form and remember it in the session. */
function captcha_new_challenge($form)
{
    $form = captcha_form_key($form);
    if (captcha_has_gd()) {
        $code = '';
        for ($i = 0; $i < 5; $i++) $code .= CAPTCHA_ALPHABET[random_int(0, strlen(CAPTCHA_ALPHABET) - 1)];
        $ch = ['type' => 'image', 'answer' => $code];
    } else {
        $a = random_int(2, 12);
        $b = random_int(1, 9);
        $ch = ['type' => 'math', 'answer' => (string) ($a + $b), 'question' => "$a + $b"];
    }
    $ch['issued'] = time();
    $_SESSION['captcha'][$form] = $ch;
    return $ch;
}

/* HTML to put inside a protected <form>. $variant: 'site' (public pages) or 'admin'. */
function captcha_field($form, $variant = 'site')
{
    if (!captcha_enabled()) return '';
    $form = captcha_form_key($form);

    // Honeypot: off-screen, not tabbable, ignored by password managers
    $html = '<div aria-hidden="true" style="position:absolute;left:-9999px;top:auto;width:1px;height:1px;overflow:hidden;">'
          . '<label>Leave this field empty<input type="text" name="website_url" value="" tabindex="-1" autocomplete="off"></label></div>';

    $wrapClass  = $variant === 'admin' ? 'form-group' : 'form-field';
    $inputClass = $variant === 'admin' ? 'form-control' : '';

    if (captcha_uses_turnstile()) {
        $_SESSION['captcha'][$form] = ['type' => 'turnstile', 'issued' => time()];
        static $scriptDone = false;
        if (!$scriptDone) {
            $html .= '<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>';
            $scriptDone = true;
        }
        return $html . '<div class="' . $wrapClass . ' captcha-field"><div class="cf-turnstile" data-sitekey="' . e(TURNSTILE_SITE_KEY) . '"></div></div>';
    }

    $ch = captcha_new_challenge($form);

    if ($ch['type'] === 'image') {
        $src = BASE_URL . 'captcha-image.php?f=' . urlencode($form);
        $html .= '<div class="' . $wrapClass . ' captcha-field">'
               . '<label>Security Check — type the characters shown</label>'
               . '<div style="display:flex;align-items:center;gap:10px;margin-bottom:8px;">'
               . '<img src="' . e($src) . '&amp;t=' . $ch['issued'] . '" alt="Security code" width="160" height="50" '
               . 'style="border:1px solid rgba(0,0,0,.12);border-radius:6px;background:#f6f3ee;" class="captcha-img">'
               . '<button type="button" aria-label="Show a new code" title="Show a new code" '
               . 'style="background:none;border:0;cursor:pointer;font-size:20px;line-height:1;color:inherit;opacity:.7;" '
               . 'onclick="var i=this.previousElementSibling;i.src=\'' . e($src) . '&amp;new=1&amp;t=\'+Date.now();'
               . 'var f=this.closest(\'form\').querySelector(\'[name=captcha_answer]\');if(f){f.value=\'\';f.focus();}">&#x21bb;</button>'
               . '</div>'
               . '<input type="text" name="captcha_answer" class="' . $inputClass . '" required maxlength="5" autocomplete="off" '
               . 'autocapitalize="characters" spellcheck="false" placeholder="Enter code" style="text-transform:uppercase;letter-spacing:3px;">'
               . '</div>';
    } else {
        $html .= '<div class="' . $wrapClass . ' captcha-field">'
               . '<label>Security Check — what is ' . e($ch['question']) . '?</label>'
               . '<input type="text" name="captcha_answer" class="' . $inputClass . '" required maxlength="3" inputmode="numeric" autocomplete="off" placeholder="Answer">'
               . '</div>';
    }
    return $html;
}

/* Check a submitted protected form. Returns '' if it passed, otherwise a message.
   Each challenge works once — the form shows a new one when re-displayed. */
function captcha_verify($form)
{
    if (!captcha_enabled()) return '';
    $form = captcha_form_key($form);
    $ch   = $_SESSION['captcha'][$form] ?? null;
    unset($_SESSION['captcha'][$form]);

    $generic = 'The security check failed. Please try again.';

    if (trim((string) ($_POST['website_url'] ?? '')) !== '') return $generic; // honeypot filled = bot
    if (!$ch) return 'The security check expired. Please try again.';
    $age = time() - (int) $ch['issued'];
    if ($age > CAPTCHA_TTL) return 'The security check expired. Please try again.';
    if ($age < CAPTCHA_MIN_SECONDS) return $generic;

    if ($ch['type'] === 'turnstile') {
        return captcha_turnstile_check((string) ($_POST['cf-turnstile-response'] ?? '')) ? '' : 'Please complete the security check.';
    }

    $given = strtoupper(preg_replace('/\s+/', '', (string) ($_POST['captcha_answer'] ?? '')));
    if ($given === '' || !hash_equals((string) $ch['answer'], $given)) {
        return $ch['type'] === 'math'
            ? 'The answer to the security question was wrong. Please try again.'
            : 'The security code was incorrect. Please try again.';
    }
    return '';
}

function captcha_turnstile_check($token)
{
    if ($token === '') return false;
    $post = http_build_query([
        'secret'   => TURNSTILE_SECRET_KEY,
        'response' => $token,
        'remoteip' => $_SERVER['REMOTE_ADDR'] ?? '',
    ]);
    $url = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $post, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10]);
        $res = curl_exec($ch);
        curl_close($ch);
    } else {
        $res = @file_get_contents($url, false, stream_context_create(['http' => [
            'method' => 'POST', 'header' => "Content-Type: application/x-www-form-urlencoded\r\n", 'content' => $post, 'timeout' => 10,
        ]]));
    }
    $data = $res ? json_decode($res, true) : null;
    return !empty($data['success']);
}

/* Draw the image for a form's current code (used by captcha-image.php). */
function captcha_render_image($form, $regenerate = false)
{
    $form = captcha_form_key($form);
    $ch = $_SESSION['captcha'][$form] ?? null;
    if ($regenerate || !$ch || $ch['type'] !== 'image') {
        $issued = $ch['issued'] ?? null;
        $ch = captcha_new_challenge($form);
        // Keep the original issue time on refresh so the minimum-time check isn't reset
        if ($issued) $_SESSION['captcha'][$form]['issued'] = $ch['issued'] = $issued;
    }
    if ($ch['type'] !== 'image' || !captcha_has_gd()) {
        http_response_code(404);
        return;
    }

    $w = 160; $h = 50;
    $img = imagecreatetruecolor($w, $h);
    imagefill($img, 0, 0, imagecolorallocate($img, 246, 243, 238));

    // Background noise
    for ($i = 0; $i < 6; $i++) {
        $c = imagecolorallocate($img, random_int(150, 210), random_int(150, 210), random_int(150, 210));
        imageline($img, random_int(0, $w), random_int(0, $h), random_int(0, $w), random_int(0, $h), $c);
    }
    for ($i = 0; $i < 220; $i++) {
        $c = imagecolorallocate($img, random_int(120, 220), random_int(120, 220), random_int(120, 220));
        imagesetpixel($img, random_int(0, $w - 1), random_int(0, $h - 1), $c);
    }

    // Each character: drawn small with the built-in font, scaled up and rotated
    $code = $ch['answer'];
    $x = 10;
    for ($i = 0; $i < strlen($code); $i++) {
        $glyph = imagecreatetruecolor(10, 16);
        $bg = imagecolorallocate($glyph, 255, 255, 255);
        imagefill($glyph, 0, 0, $bg);
        imagecolortransparent($glyph, $bg);
        $fg = imagecolorallocate($glyph, random_int(20, 90), random_int(20, 70), random_int(10, 60));
        imagestring($glyph, 5, 1, 0, $code[$i], $fg);

        $big = imagecreatetruecolor(24, 34);
        $bbg = imagecolorallocate($big, 255, 255, 255);
        imagefill($big, 0, 0, $bbg);
        imagecolortransparent($big, $bbg);
        imagecopyresized($big, $glyph, 0, 0, 0, 0, 24, 34, 10, 16);
        $rot = imagerotate($big, random_int(-22, 22), $bbg);
        imagecolortransparent($rot, $bbg);

        imagecopy($img, $rot, $x, random_int(2, max(2, $h - imagesy($rot) - 2)), 0, 0, imagesx($rot), imagesy($rot));
        $x += random_int(26, 30);
        imagedestroy($glyph); imagedestroy($big); imagedestroy($rot);
    }

    // A couple of lines across the text
    for ($i = 0; $i < 2; $i++) {
        $c = imagecolorallocate($img, random_int(60, 140), random_int(50, 120), random_int(40, 100));
        imageline($img, 0, random_int(10, $h - 10), $w, random_int(10, $h - 10), $c);
    }

    header('Content-Type: image/png');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    imagepng($img);
    imagedestroy($img);
}
