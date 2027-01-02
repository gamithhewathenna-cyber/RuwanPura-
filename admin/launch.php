<?php
/**
 * Website launch page — a full-screen (16:9) reveal for the launch event.
 *
 * - Full administrators only (same permission as Website Settings).
 * - Available while "Website Launch Mode" is on (Settings → Maintenance).
 * - "Launch Website" turns maintenance mode off (site goes public), switches
 *   launch mode off, plays the gemstone unveiling and opens the live home page.
 * - "Rehearse" plays the same animation without changing anything.
 */
require_once __DIR__ . '/auth.php';
require_admin();
require_role('settings');

header('Cache-Control: no-store, no-cache, must-revalidate');
header('X-Robots-Tag: noindex, nofollow');

$launchOn = setting('launch_mode') === '1';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    if (!verify_csrf()) {
        get_flash(); // drop the flash verify_csrf() set; the page shows its own message
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Security token expired. Reload this page and press Launch again.']);
        exit;
    }
    if (($_POST['action'] ?? '') !== 'launch' || !$launchOn) {
        http_response_code(409);
        echo json_encode(['ok' => false, 'error' => 'Website Launch Mode is off. Turn it on in Website Settings → Maintenance.']);
        exit;
    }
    update_setting('maintenance_mode', '0'); // the website is now public
    update_setting('launch_mode', '0');
    update_setting('launched_at', date('Y-m-d H:i:s'));
    echo json_encode(['ok' => true, 'redirect' => BASE_URL]);
    exit;
}

$siteName    = setting('site_name', 'Ruwanpura Gems');
$maintenance = setting('maintenance_mode') === '1';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex, nofollow">
<title>Website Launch — <?= e($siteName) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,500;0,600;1,500;1,600&family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">
<style>
:root {
    --W: min(100vw, calc(100vh * 16 / 9));   /* stage width: always 16:9, letterboxed */
    --gold: linear-gradient(180deg, #fbe9b0 0%, #e8c374 42%, #c79a45 72%, #a87a2c 100%);
    --gold-text: linear-gradient(180deg, #f9e4a6 0%, #e6bf6c 45%, #c2913c 100%);
}
* { box-sizing: border-box; margin: 0; padding: 0; }
html, body { height: 100%; overflow: hidden; }
body {
    background: radial-gradient(120% 90% at 50% -10%, #2a57b3 0%, #0f2f7d 28%, #071d55 55%, #030c2b 100%);
    color: #fff; font-family: 'Poppins', sans-serif;
    -webkit-font-smoothing: antialiased;
}
body.idle { cursor: none; }

.stage {
    position: absolute; left: 50%; top: 50%;
    width: var(--W); height: calc(var(--W) * 9 / 16);
    transform: translate(-50%, -50%);
}
.scene { position: absolute; inset: 0; width: 100%; height: 100%; overflow: visible; }

/* ---------- Headings ---------- */
.heading {
    position: absolute; left: 0; right: 0; top: 7.5%;
    text-align: center; pointer-events: none;
    transition: opacity .9s ease, transform 1.2s cubic-bezier(.2,.7,.2,1), filter .9s ease;
}
.heading .small {
    font-weight: 400; letter-spacing: .01em;
    font-size: calc(var(--W) * .031); line-height: 1.2; color: #f4f6ff;
}
.heading .big {
    font-family: 'Cormorant Garamond', serif; font-style: italic; font-weight: 600;
    font-size: calc(var(--W) * .072); line-height: 1.05; letter-spacing: -.005em;
    margin-top: calc(var(--W) * .004);
    text-shadow: 0 calc(var(--W) * .004) calc(var(--W) * .02) rgba(0, 8, 40, .35);
}
.heading .big .gold {
    background: var(--gold-text); -webkit-background-clip: text; background-clip: text; color: transparent;
    text-shadow: none; filter: drop-shadow(0 calc(var(--W) * .003) calc(var(--W) * .012) rgba(0, 8, 40, .4));
    padding-right: .06em;
}
.heading .rule {
    width: calc(var(--W) * .064); height: max(1px, calc(var(--W) * .0013));
    margin: calc(var(--W) * .018) auto 0; background: var(--gold);
}
.heading.after { opacity: 0; transform: translateY(calc(var(--W) * .02)); filter: blur(6px); }
.heading.before.out { opacity: 0; transform: translateY(calc(var(--W) * -.02)); filter: blur(6px); }
.heading.after.in { opacity: 1; transform: none; filter: none; }

/* ---------- Launch button ---------- */
.launch-btn {
    position: absolute; left: 50%; top: 90%;
    transform: translate(-50%, -50%);
    width: calc(var(--W) * .28); height: calc(var(--W) * .053);
    border: 0; border-radius: 999px; cursor: pointer;
    display: flex; align-items: center; justify-content: center; gap: calc(var(--W) * .018);
    padding-left: calc(var(--W) * .016);
    background: var(--gold); color: #0b1430;
    font-family: 'Poppins', sans-serif; font-weight: 500; font-size: calc(var(--W) * .0185); letter-spacing: .005em;
    box-shadow:
        0 0 0 max(1px, calc(var(--W) * .0008)) rgba(255, 240, 200, .55) inset,
        0 calc(var(--W) * -.003) calc(var(--W) * .006) rgba(120, 80, 20, .35) inset,
        0 calc(var(--W) * .008) calc(var(--W) * .03) rgba(0, 0, 0, .35),
        0 calc(var(--W) * .012) calc(var(--W) * .05) rgba(232, 190, 110, .28);
    transition: transform .25s ease, box-shadow .25s ease, opacity .7s ease, filter .25s ease;
    animation: breathe 3.2s ease-in-out infinite;
}
.launch-btn::after {    /* soft golden glow on the floor under the button */
    content: ''; position: absolute; left: 20%; right: 20%; bottom: -34%; height: 30%;
    background: radial-gradient(50% 50% at 50% 50%, rgba(255, 214, 140, .55), transparent 70%);
    filter: blur(calc(var(--W) * .004)); pointer-events: none;
}
.launch-btn:hover { transform: translate(-50%, -50%) scale(1.03); filter: brightness(1.06); }
.launch-btn:focus-visible { outline: max(2px, calc(var(--W) * .0015)) solid #fff3cf; outline-offset: calc(var(--W) * .004); }
.launch-btn .play {
    width: calc(var(--W) * .033); height: calc(var(--W) * .033); border-radius: 50%;
    background: #0b1430; display: grid; place-items: center; flex: none;
}
.launch-btn .play svg { width: 38%; height: 38%; margin-left: 10%; fill: #fff; }
.launch-btn.pressed { transform: translate(-50%, -50%) scale(.96); animation: none; }
.launch-btn.gone { opacity: 0; transform: translate(-50%, -30%) scale(.92); pointer-events: none; animation: none; }
@keyframes breathe {
    0%, 100% { box-shadow: 0 0 0 max(1px, calc(var(--W) * .0008)) rgba(255,240,200,.55) inset, 0 calc(var(--W) * -.003) calc(var(--W) * .006) rgba(120,80,20,.35) inset, 0 calc(var(--W) * .008) calc(var(--W) * .03) rgba(0,0,0,.35), 0 calc(var(--W) * .012) calc(var(--W) * .05) rgba(232,190,110,.22); }
    50%      { box-shadow: 0 0 0 max(1px, calc(var(--W) * .0008)) rgba(255,240,200,.55) inset, 0 calc(var(--W) * -.003) calc(var(--W) * .006) rgba(120,80,20,.35) inset, 0 calc(var(--W) * .008) calc(var(--W) * .03) rgba(0,0,0,.35), 0 calc(var(--W) * .012) calc(var(--W) * .07) rgba(232,190,110,.45); }
}

/* ---------- Scene animation ---------- */
#hood, #backDrape, #gemWrap, #rays, #gemGlow, #floorGlow { transform-box: view-box; }
#hood      { transform-origin: 800px 330px; }
#backDrape { transform-origin: 800px 760px; }
#gemWrap   { transform-origin: 800px 555px; }
#rays      { transform-origin: 800px 555px; opacity: 0; }
#gemGlow   { transform-origin: 800px 555px; }

.launching #hood {
    animation: hoodLift 2.6s cubic-bezier(.55, .05, .3, 1) .15s forwards;
}
@keyframes hoodLift {
    0%   { transform: none; opacity: 1; }
    18%  { transform: translate(0, 14px) scale(1.01, .98); opacity: 1; }
    100% { transform: translate(260px, -760px) rotate(14deg) scale(1.25, .7); opacity: 0; }
}
.launching #backDrape {
    animation: drapeSink 2.8s cubic-bezier(.5, 0, .25, 1) .55s forwards;
}
@keyframes drapeSink {
    0%   { transform: none; opacity: 1; }
    100% { transform: translate(0, 150px) scale(1.35, .55); opacity: 0; }
}
.launching #gemWrap { animation: gemRise 3.4s cubic-bezier(.3, .6, .2, 1) .9s forwards; }
@keyframes gemRise {
    0%   { transform: none; }
    100% { transform: translate(0, -28px) scale(1.1); }
}
.launching #gemGlow { animation: glowUp 3s ease .9s forwards; }
@keyframes glowUp {
    0%   { opacity: .55; transform: scale(1); }
    100% { opacity: 1;   transform: scale(1.6); }
}
.launching #rays { animation: raysIn 2.4s ease 1.4s forwards, spin 40s linear 1.4s infinite; }
@keyframes raysIn { to { opacity: .55; } }
@keyframes spin   { to { transform: rotate(360deg); } }
.launching #floorGlow { animation: floorUp 3s ease 1s forwards; }
@keyframes floorUp { to { opacity: 1; } }
#floorGlow { opacity: .6; }

/* sparkle on the facets once unveiled */
.glint { opacity: 0; }
.revealed .glint { animation: glint 2.8s ease-in-out infinite; }
@keyframes glint { 0%, 100% { opacity: 0; } 45%, 55% { opacity: .85; } }
#sweep { opacity: 0; }
.revealed #sweep { animation: sweep 3.6s ease-in-out .2s infinite; }
@keyframes sweep {
    0%   { opacity: 0;  transform: translateX(-560px); }
    15%  { opacity: .9; }
    60%  { opacity: .9; }
    100% { opacity: 0;  transform: translateX(560px); }
}

/* ambient dust */
.dust { position: absolute; inset: 0; pointer-events: none; overflow: hidden; }
.dust i {
    position: absolute; border-radius: 50%; background: #cfe0ff;
    box-shadow: 0 0 6px 1px rgba(160, 195, 255, .8);
    animation: float linear infinite; opacity: 0;
}
@keyframes float {
    0%   { transform: translateY(0); opacity: 0; }
    15%  { opacity: var(--o, .5); }
    85%  { opacity: var(--o, .5); }
    100% { transform: translateY(calc(var(--W) * -.2)); opacity: 0; }
}

/* sparks burst */
.spark {
    position: absolute; left: 50%; top: 61.6%; border-radius: 50%; pointer-events: none;
    background: radial-gradient(circle, #fff 0%, #d9e6ff 35%, rgba(120,170,255,0) 70%);
}

/* final transition into the live website */
.finale {
    position: fixed; inset: 0; pointer-events: none; opacity: 0;
    background: radial-gradient(circle at 50% 58%, #ffffff 0%, #fff6de 18%, #f4d48c 38%, #1a3f9c 70%, #061a4d 100%);
    transform: scale(.2); transform-origin: 50% 58%;
    transition: opacity 1.1s ease, transform 1.6s cubic-bezier(.6, 0, .2, 1);
}
.finale.go { opacity: 1; transform: scale(3); }
.finale-white { position: fixed; inset: 0; background: #fff; opacity: 0; pointer-events: none; transition: opacity .7s ease .9s; }
.finale.go + .finale-white { opacity: 1; }

/* ---------- Corner controls (hide when idle) ---------- */
.controls {
    position: fixed; top: 18px; right: 18px; display: flex; gap: 8px; z-index: 5;
    transition: opacity .4s ease;
}
.controls a, .controls button {
    font: 500 12px 'Poppins', sans-serif; color: rgba(225, 233, 255, .85); text-decoration: none;
    background: rgba(255, 255, 255, .07); border: 1px solid rgba(255, 255, 255, .14);
    padding: 7px 12px; border-radius: 999px; cursor: pointer; backdrop-filter: blur(6px);
}
.controls a:hover, .controls button:hover { background: rgba(255, 255, 255, .14); color: #fff; }
body.idle .controls, .launching .controls { opacity: 0; pointer-events: none; }
.badge {
    position: fixed; top: 18px; left: 18px; z-index: 5;
    font: 500 12px 'Poppins', sans-serif; color: #0b1430; background: #f4d48c;
    padding: 6px 12px; border-radius: 999px; display: none;
}
.rehearsal .badge { display: block; }
.toast {
    position: fixed; left: 50%; bottom: 5%; transform: translateX(-50%); z-index: 6;
    background: rgba(120, 20, 30, .92); color: #fff; font: 400 14px 'Poppins', sans-serif;
    padding: 12px 20px; border-radius: 10px; display: none; max-width: 90vw; text-align: center;
}

/* ---------- "Launch mode is off" card ---------- */
.off-card {
    position: absolute; left: 50%; top: 50%; transform: translate(-50%, -50%);
    width: min(520px, 90vw); text-align: center; padding: 40px 36px;
    background: rgba(255, 255, 255, .06); border: 1px solid rgba(255, 255, 255, .14);
    border-radius: 18px; backdrop-filter: blur(10px);
}
.off-card h1 { font-family: 'Cormorant Garamond', serif; font-weight: 600; font-size: 34px; margin-bottom: 12px; }
.off-card p { color: rgba(225, 233, 255, .8); font-size: 14.5px; line-height: 1.7; margin-bottom: 24px; }
.off-card a {
    display: inline-block; padding: 12px 26px; border-radius: 999px; text-decoration: none;
    background: var(--gold); color: #0b1430; font-weight: 500; font-size: 14px; margin: 4px;
}
.off-card a.ghost { background: transparent; color: #e6ecff; border: 1px solid rgba(255, 255, 255, .25); }

@media (prefers-reduced-motion: reduce) {
    .launch-btn { animation: none; }
    .dust { display: none; }
}
</style>
</head>
<body>
<?php if (!$launchOn): ?>
    <div class="off-card">
        <?php if (!$maintenance): ?>
            <h1>Your website is live</h1>
            <p>Maintenance mode is off, so everyone can visit the website.<?= setting('launched_at') ? ' It was launched on ' . e(date('j F Y \a\t g:i a', strtotime(setting('launched_at')))) . '.' : '' ?></p>
            <a href="<?= BASE_URL ?>">View website</a>
            <a href="<?= BASE_URL ?>admin/settings.php#maintenance" class="ghost">Settings</a>
        <?php else: ?>
            <h1>Website Launch Mode is off</h1>
            <p>Turn on <strong>Website Launch Mode</strong> in Website Settings → Maintenance, then open this page again on the event screen.</p>
            <a href="<?= BASE_URL ?>admin/settings.php#maintenance">Open settings</a>
            <a href="<?= BASE_URL ?>admin/index.php" class="ghost">Dashboard</a>
        <?php endif; ?>
    </div>
</body>
</html>
<?php exit; endif; ?>

<div class="controls">
    <button type="button" id="fsBtn">Full screen (F)</button>
    <button type="button" id="rehearseBtn">Rehearse</button>
    <a href="<?= BASE_URL ?>admin/settings.php#maintenance">Exit</a>
</div>
<div class="badge">Rehearsal — the website will not change</div>

<main class="stage" id="stage">
    <svg class="scene" id="scene" viewBox="0 0 1600 900" preserveAspectRatio="xMidYMid meet" aria-hidden="true">
        <defs>
            <radialGradient id="spot" cx="50%" cy="0%" r="75%">
                <stop offset="0" stop-color="#5d86e0" stop-opacity=".55"/>
                <stop offset=".45" stop-color="#2a55b5" stop-opacity=".18"/>
                <stop offset="1" stop-color="#0a1f5c" stop-opacity="0"/>
            </radialGradient>
            <linearGradient id="floor" x1="0" y1="0" x2="0" y2="1">
                <stop offset="0" stop-color="#0a2466" stop-opacity="0"/>
                <stop offset=".25" stop-color="#061a4f" stop-opacity=".55"/>
                <stop offset="1" stop-color="#020a26" stop-opacity=".95"/>
            </linearGradient>
            <radialGradient id="floorGlowGrad" cx="50%" cy="50%" r="50%">
                <stop offset="0" stop-color="#4f8bff" stop-opacity=".95"/>
                <stop offset=".4" stop-color="#2a5fe0" stop-opacity=".45"/>
                <stop offset="1" stop-color="#0b2a8a" stop-opacity="0"/>
            </radialGradient>
            <radialGradient id="gemGlowGrad" cx="50%" cy="50%" r="50%">
                <stop offset="0" stop-color="#3f7bff" stop-opacity=".75"/>
                <stop offset=".5" stop-color="#1f4fd8" stop-opacity=".25"/>
                <stop offset="1" stop-color="#0b2a8a" stop-opacity="0"/>
            </radialGradient>
            <linearGradient id="ray" x1="0" y1="0" x2="1" y2="0">
                <stop offset="0" stop-color="#bcd3ff" stop-opacity=".0"/>
                <stop offset=".15" stop-color="#d8e5ff" stop-opacity=".55"/>
                <stop offset="1" stop-color="#8fb1ff" stop-opacity="0"/>
            </linearGradient>

            <!-- satin -->
            <linearGradient id="satinBack" x1="0" y1="0" x2="1" y2="0">
                <stop offset="0"   stop-color="#0a1f6e"/>
                <stop offset=".18" stop-color="#1b3fa8"/>
                <stop offset=".3"  stop-color="#2f5cd0"/>
                <stop offset=".42" stop-color="#173896"/>
                <stop offset=".58" stop-color="#1a3c9f"/>
                <stop offset=".72" stop-color="#2e5acb"/>
                <stop offset=".85" stop-color="#16348f"/>
                <stop offset="1"   stop-color="#0a1d66"/>
            </linearGradient>
            <linearGradient id="satinBackV" x1="0" y1="0" x2="0" y2="1">
                <stop offset="0" stop-color="#000" stop-opacity="0"/>
                <stop offset=".75" stop-color="#000" stop-opacity=".1"/>
                <stop offset="1" stop-color="#010824" stop-opacity=".55"/>
            </linearGradient>
            <linearGradient id="satinHood" x1="0" y1="0" x2="1" y2=".35">
                <stop offset="0"   stop-color="#1a3aa0"/>
                <stop offset=".2"  stop-color="#3b6ae0"/>
                <stop offset=".38" stop-color="#2450c4"/>
                <stop offset=".55" stop-color="#3a68dc"/>
                <stop offset=".75" stop-color="#1c3fa6"/>
                <stop offset="1"   stop-color="#0d2577"/>
            </linearGradient>
            <linearGradient id="hoodShade" x1="0" y1="0" x2="0" y2="1">
                <stop offset="0" stop-color="#ffffff" stop-opacity=".12"/>
                <stop offset=".35" stop-color="#ffffff" stop-opacity="0"/>
                <stop offset="1" stop-color="#020b30" stop-opacity=".55"/>
            </linearGradient>
            <linearGradient id="hemUnder" x1="0" y1="0" x2="0" y2="1">
                <stop offset="0" stop-color="#0b2370"/>
                <stop offset="1" stop-color="#06184f"/>
            </linearGradient>
            <filter id="soft" x="-20%" y="-20%" width="140%" height="140%"><feGaussianBlur stdDeviation="7"/></filter>
            <filter id="softer" x="-50%" y="-50%" width="200%" height="200%"><feGaussianBlur stdDeviation="22"/></filter>
            <filter id="hemShadow" x="-20%" y="-40%" width="140%" height="180%"><feGaussianBlur stdDeviation="10"/></filter>

            <!-- gem -->
            <clipPath id="gemClip"><ellipse cx="0" cy="0" rx="245" ry="182"/></clipPath>
            <radialGradient id="gemBody" cx="50%" cy="55%" r="60%">
                <stop offset="0" stop-color="#2b5cff"/>
                <stop offset=".6" stop-color="#0f31b8"/>
                <stop offset="1" stop-color="#061a6e"/>
            </radialGradient>
            <radialGradient id="gemVolume" cx="50%" cy="45%" r="55%">
                <stop offset=".55" stop-color="#000a40" stop-opacity="0"/>
                <stop offset="1" stop-color="#000a40" stop-opacity=".55"/>
            </radialGradient>
            <radialGradient id="gemCore" cx="50%" cy="50%" r="50%">
                <stop offset="0" stop-color="#6f9bff" stop-opacity=".55"/>
                <stop offset="1" stop-color="#2d5cff" stop-opacity="0"/>
            </radialGradient>
            <linearGradient id="sweepGrad" x1="0" y1="0" x2="1" y2="0">
                <stop offset="0" stop-color="#fff" stop-opacity="0"/>
                <stop offset=".5" stop-color="#fff" stop-opacity=".55"/>
                <stop offset="1" stop-color="#fff" stop-opacity="0"/>
            </linearGradient>
            <linearGradient id="reflFade" x1="0" y1="0" x2="0" y2="1">
                <stop offset="0" stop-color="#fff" stop-opacity=".28"/>
                <stop offset=".55" stop-color="#fff" stop-opacity="0"/>
            </linearGradient>
            <mask id="reflMask"><rect x="500" y="737" width="600" height="200" fill="url(#reflFade)"/></mask>
        </defs>

        <!-- stage light + floor -->
        <rect x="-400" y="-100" width="2400" height="1100" fill="url(#spot)"/>
        <rect x="-400" y="640" width="2400" height="400" fill="url(#floor)"/>
        <ellipse id="floorGlow" cx="800" cy="748" rx="520" ry="58" fill="url(#floorGlowGrad)"/>

        <!-- light rays (after unveiling) -->
        <g id="rays"></g>

        <!-- satin lying behind the gem -->
        <g id="backDrape">
            <path fill="url(#satinBack)" d="M-60 742 C 110 730 250 705 360 648 C 455 598 515 488 590 412 C 660 342 735 318 800 318 C 875 318 950 338 1020 402 C 1098 474 1150 590 1255 652 C 1355 708 1480 726 1660 730 L 1660 800 C 1320 784 1040 772 800 772 C 560 772 280 784 -60 800 Z"/>
            <path fill="url(#satinBackV)" d="M-60 742 C 110 730 250 705 360 648 C 455 598 515 488 590 412 C 660 342 735 318 800 318 C 875 318 950 338 1020 402 C 1098 474 1150 590 1255 652 C 1355 708 1480 726 1660 730 L 1660 800 C 1320 784 1040 772 800 772 C 560 772 280 784 -60 800 Z"/>
            <!-- folds -->
            <g filter="url(#soft)" opacity=".75">
                <path d="M40 748 C 180 730 300 700 400 640 C 470 596 520 520 560 470" stroke="#6e94ff" stroke-width="10" fill="none" opacity=".55"/>
                <path d="M150 770 C 280 752 390 716 470 660 C 520 622 545 585 565 545" stroke="#04113f" stroke-width="18" fill="none" opacity=".6"/>
                <path d="M1560 752 C 1420 736 1310 706 1230 650 C 1170 606 1130 540 1095 480" stroke="#6e94ff" stroke-width="10" fill="none" opacity=".5"/>
                <path d="M1470 772 C 1340 756 1250 726 1180 676 C 1140 646 1120 620 1105 590" stroke="#04113f" stroke-width="18" fill="none" opacity=".6"/>
                <path d="M260 740 C 330 724 380 700 430 668" stroke="#8fb0ff" stroke-width="5" fill="none" opacity=".5"/>
                <path d="M1340 742 C 1280 728 1230 706 1190 680" stroke="#8fb0ff" stroke-width="5" fill="none" opacity=".45"/>
            </g>
        </g>

        <!-- glow + gem -->
        <ellipse id="gemGlow" cx="800" cy="575" rx="330" ry="230" fill="url(#gemGlowGrad)" filter="url(#softer)" opacity=".55"/>
        <g id="gemReflection" mask="url(#reflMask)">
            <use href="#gemWrap" transform="translate(0 1474) scale(1 -1)"/>
        </g>
        <g id="gemWrap">
            <g id="gem" transform="translate(800 555)">
                <ellipse rx="245" ry="182" fill="url(#gemBody)"/>
                <g id="facets"></g>
                <ellipse rx="150" ry="110" fill="url(#gemCore)"/>
                <g id="glints"></g>
                <g clip-path="url(#gemClip)">
                    <rect id="sweep" x="-160" y="-220" width="160" height="440" fill="url(#sweepGrad)" transform="skewX(-18)" style="mix-blend-mode:screen"/>
                </g>
                <ellipse rx="245" ry="182" fill="url(#gemVolume)"/>
                <ellipse rx="244" ry="181" fill="none" stroke="#a9c2ff" stroke-opacity=".55" stroke-width="2"/>
            </g>
        </g>

        <!-- satin hood over the gem -->
        <g id="hood">
            <path d="M560 520 C 620 450 720 420 805 420 C 900 420 990 455 1050 540 L 1050 600 C 990 520 900 480 805 480 C 720 480 630 510 580 570 Z"
                  fill="#010a30" opacity=".6" filter="url(#hemShadow)"/>
            <path fill="url(#satinHood)" d="M488 752 C 515 650 530 530 592 440 C 650 358 735 326 812 326 C 905 326 992 360 1050 432 C 1104 500 1090 572 1118 648 C 1136 700 1160 734 1215 752 L 1100 756 C 1085 666 1072 580 1040 512 C 996 450 906 408 806 410 C 702 412 628 456 598 532 C 578 590 572 676 560 756 Z"/>
            <path fill="url(#hoodShade)" d="M488 752 C 515 650 530 530 592 440 C 650 358 735 326 812 326 C 905 326 992 360 1050 432 C 1104 500 1090 572 1118 648 C 1136 700 1160 734 1215 752 L 1100 756 C 1085 666 1072 580 1040 512 C 996 450 906 408 806 410 C 702 412 628 456 598 532 C 578 590 572 676 560 756 Z"/>
            <!-- inside of the hem -->
            <path fill="url(#hemUnder)" d="M598 532 C 628 456 702 412 806 410 C 906 408 996 450 1040 512 C 990 462 905 428 806 430 C 712 432 640 470 598 532 Z"/>
            <g filter="url(#soft)">
                <path d="M620 404 C 680 356 748 342 812 342 C 880 342 940 360 990 396" stroke="#b5ccff" stroke-width="6" fill="none" opacity=".45"/>
                <path d="M540 700 C 552 610 566 530 612 470" stroke="#7aa0ff" stroke-width="8" fill="none" opacity=".5"/>
                <path d="M1100 660 C 1086 600 1082 540 1058 490" stroke="#071a5c" stroke-width="16" fill="none" opacity=".7"/>
                <path d="M1170 740 C 1140 712 1126 680 1116 640" stroke="#6f95ff" stroke-width="6" fill="none" opacity=".45"/>
            </g>
        </g>
    </svg>

    <div class="dust" id="dust"></div>

    <header class="heading before" id="headBefore">
        <div class="small">Welcome to Our</div>
        <div class="big">New <span class="gold">Website</span></div>
        <div class="rule"></div>
    </header>
    <header class="heading after" id="headAfter">
        <div class="small"><?= e($siteName) ?></div>
        <div class="big">We Are <span class="gold">Live</span></div>
        <div class="rule"></div>
    </header>

    <button type="button" class="launch-btn" id="launchBtn">
        Launch Website
        <span class="play"><svg viewBox="0 0 10 12"><path d="M0 0 L10 6 L0 12 Z"/></svg></span>
    </button>
</main>

<div class="finale" id="finale"></div>
<div class="finale-white"></div>
<div class="toast" id="toast"></div>

<script>
(function () {
    'use strict';
    var CSRF = <?= json_encode(csrf_token()) ?>;
    var ENDPOINT = <?= json_encode(BASE_URL . 'admin/launch.php') ?>;
    var SVGNS = 'http://www.w3.org/2000/svg';
    var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    /* ---------- build the gemstone (oval brilliant, top view) ---------- */
    var rx = 245, ry = 182, seed = 7;
    function rnd() { seed = (seed * 9301 + 49297) % 233280; return seed / 233280; }
    function P(deg, r) { var a = deg * Math.PI / 180; return [Math.cos(a) * rx * r, Math.sin(a) * ry * r]; }
    var G = [], T = [], S = [], i, j;
    for (i = 0; i < 16; i++) G.push(P(i * 22.5, 1));
    for (j = 0; j < 8; j++) { T.push(P(j * 45 + 22.5, .5)); S.push(P(j * 45, .74)); }
    var facets = [];
    for (j = 0; j < 8; j++) {
        var jp = (j + 1) % 8, jm = (j + 7) % 8;
        facets.push({ pts: [T[jm], T[j], S[j]], tilt: .35 });                                     // star
        facets.push({ pts: [S[j], T[j], S[jp], G[2 * j + 1]], tilt: .6 });                         // bezel
        facets.push({ pts: [S[j], G[(2 * j + 15) % 16], G[2 * j]], tilt: .85 });                   // upper girdle
        facets.push({ pts: [S[j], G[2 * j], G[2 * j + 1]], tilt: .85 });
    }
    var L = [.55, -.75];               // light from the upper right
    var facetsG = document.getElementById('facets'), glintsG = document.getElementById('glints');
    function poly(pts) { return pts.map(function (p) { return p[0].toFixed(1) + ',' + p[1].toFixed(1); }).join(' '); }
    facets.forEach(function (f, k) {
        var cx = 0, cy = 0;
        f.pts.forEach(function (p) { cx += p[0] / rx; cy += p[1] / ry; });
        cx /= f.pts.length; cy /= f.pts.length;
        var len = Math.hypot(cx, cy) || 1, nx = cx / len, ny = cy / len;
        var lit = Math.max(0, nx * L[0] + ny * L[1]) * f.tilt;
        var back = Math.max(0, -(nx * L[0] + ny * L[1])) * f.tilt;   // light passing through the far side
        var b = .34 + lit * .55 + back * .28 + (rnd() - .5) * .34;
        if (k % 7 === 3) b *= .45;                                         // deep contrast facets
        var light = Math.max(8, Math.min(92, 10 + b * 62));
        var sat = light > 70 ? 70 : 96;
        var el = document.createElementNS(SVGNS, 'polygon');
        el.setAttribute('points', poly(f.pts));
        el.setAttribute('fill', 'hsl(' + (224 + (rnd() - .5) * 6).toFixed(0) + ',' + sat + '%,' + light.toFixed(0) + '%)');
        el.setAttribute('stroke', 'rgba(170,200,255,.28)');
        el.setAttribute('stroke-width', '1');
        facetsG.appendChild(el);
        if (light > 58 || rnd() > .82) {                                   // facets that sparkle after the reveal
            var g = document.createElementNS(SVGNS, 'polygon');
            g.setAttribute('points', poly(f.pts));
            g.setAttribute('fill', '#eef4ff');
            g.setAttribute('class', 'glint');
            g.style.animationDelay = (rnd() * 2.8).toFixed(2) + 's';
            glintsG.appendChild(g);
        }
    });
    // table facet + two bright reflections like a studio-lit stone
    var table = document.createElementNS(SVGNS, 'polygon');
    table.setAttribute('points', poly(T));
    table.setAttribute('fill', 'hsl(226,98%,42%)');
    table.setAttribute('stroke', 'rgba(170,200,255,.35)');
    facetsG.appendChild(table);
    T.forEach(function (p, n) {                                            // pavilion seen through the table
        var q = T[(n + 1) % 8], mid = [(p[0] + q[0]) * .5, (p[1] + q[1]) * .5];
        [[[0, 0], p, mid], [[0, 0], mid, q]].forEach(function (tri, h) {
            var el = document.createElementNS(SVGNS, 'polygon');
            el.setAttribute('points', poly(tri));
            var lt = (n + h) % 2 ? 30 + rnd() * 12 : 46 + rnd() * 16;
            el.setAttribute('fill', 'hsl(226,100%,' + lt.toFixed(0) + '%)');
            el.setAttribute('stroke', 'rgba(190,215,255,.22)');
            facetsG.appendChild(el);
        });
    });
    var inner = document.createElementNS(SVGNS, 'polygon');
    inner.setAttribute('points', poly(T.map(function (p) { return [p[0] * .55, p[1] * .55]; })));
    inner.setAttribute('fill', 'hsla(222,100%,62%,.35)');
    inner.setAttribute('stroke', 'rgba(200,222,255,.4)');
    facetsG.appendChild(inner);
    [[T[6], T[7], S[7]], [S[7], T[7], S[0], G[15]], [T[0], T[7], [T[0][0] * .55, T[0][1] * .55], [T[7][0] * .55, T[7][1] * .55]]].forEach(function (pts, n) {
        var hl = document.createElementNS(SVGNS, 'polygon');
        hl.setAttribute('points', poly(pts));
        hl.setAttribute('fill', n === 1 ? '#f4f8ff' : '#c9dbff');
        hl.setAttribute('opacity', n === 1 ? '.92' : '.7');
        facetsG.appendChild(hl);
    });

    /* ---------- light rays ---------- */
    var rays = document.getElementById('rays');
    for (i = 0; i < 18; i++) {
        var ray = document.createElementNS(SVGNS, 'polygon');
        var w = 10 + rnd() * 22, len2 = 650 + rnd() * 350;
        ray.setAttribute('points', '0,0 ' + len2 + ',' + (-w) + ' ' + len2 + ',' + w);
        ray.setAttribute('fill', 'url(#ray)');
        ray.setAttribute('transform', 'translate(800 555) rotate(' + (i * 20 + rnd() * 8).toFixed(1) + ')');
        rays.appendChild(ray);
    }

    /* ---------- ambient dust ---------- */
    var dust = document.getElementById('dust');
    if (!reduced) for (i = 0; i < 34; i++) {
        var d = document.createElement('i'), s = 1 + rnd() * 2.4;
        d.style.cssText = 'left:' + (8 + rnd() * 84) + '%;top:' + (35 + rnd() * 55) + '%;width:' + s + 'px;height:' + s + 'px;'
            + 'animation-duration:' + (9 + rnd() * 10) + 's;animation-delay:' + (-rnd() * 18) + 's;--o:' + (.25 + rnd() * .5);
        dust.appendChild(d);
    }

    /* ---------- controls ---------- */
    var body = document.body, idleTimer;
    function wake() { body.classList.remove('idle'); clearTimeout(idleTimer); idleTimer = setTimeout(function () { body.classList.add('idle'); }, 2500); }
    ['mousemove', 'mousedown', 'touchstart', 'keydown'].forEach(function (ev) { document.addEventListener(ev, wake, { passive: true }); });
    wake();
    function toggleFs() {
        if (!document.fullscreenElement) { (document.documentElement.requestFullscreen || function () {}).call(document.documentElement); }
        else if (document.exitFullscreen) { document.exitFullscreen(); }
    }
    document.getElementById('fsBtn').addEventListener('click', toggleFs);
    document.addEventListener('keydown', function (e) { if ((e.key === 'f' || e.key === 'F') && !e.ctrlKey && !e.metaKey) toggleFs(); });
    var rehearsal = /[?&]rehearse=1/.test(location.search);
    if (rehearsal) body.classList.add('rehearsal');
    document.getElementById('rehearseBtn').addEventListener('click', function () {
        location.href = ENDPOINT + (rehearsal ? '' : '?rehearse=1');
    });
    document.getElementById('rehearseBtn').textContent = rehearsal ? 'End rehearsal' : 'Rehearse';

    function toast(msg) {
        var t = document.getElementById('toast');
        t.textContent = msg; t.style.display = 'block';
    }

    /* ---------- sparks ---------- */
    function burst() {
        if (reduced) return;
        var stage = document.getElementById('stage'), W = stage.clientWidth;
        for (var n = 0; n < 70; n++) {
            var sp = document.createElement('div'), size = (2 + Math.random() * 7) * W / 1600;
            sp.className = 'spark';
            sp.style.width = sp.style.height = size + 'px';
            stage.appendChild(sp);
            var ang = Math.random() * Math.PI * 2, dist = (180 + Math.random() * 520) * W / 1600;
            var dx = Math.cos(ang) * dist, dy = Math.sin(ang) * dist * .75 - 60 * W / 1600;
            sp.animate([
                { transform: 'translate(-50%,-50%) scale(1)', opacity: 0 },
                { opacity: 1, offset: .12 },
                { transform: 'translate(calc(-50% + ' + dx + 'px), calc(-50% + ' + dy + 'px)) scale(.3)', opacity: 0 }
            ], { duration: 1600 + Math.random() * 1800, delay: Math.random() * 500, easing: 'cubic-bezier(.15,.7,.3,1)', fill: 'forwards' });
        }
    }

    /* ---------- launch ---------- */
    var btn = document.getElementById('launchBtn'), busy = false;
    function sleep(ms) { return new Promise(function (r) { setTimeout(r, reduced ? Math.min(ms, 400) : ms); }); }

    function goLive() {
        if (rehearsal) return Promise.resolve({ ok: true, redirect: ENDPOINT + '?rehearse=1' });
        var fd = new FormData();
        fd.append('csrf', CSRF);
        fd.append('action', 'launch');
        return fetch(ENDPOINT, { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(function (r) { return r.json().catch(function () { return { ok: false, error: 'Unexpected server response (' + r.status + '). Please reload and try again.' }; }); })
            .catch(function () { return { ok: false, error: 'Could not reach the server. Check the internet connection and press Launch again.' }; });
    }

    btn.addEventListener('click', function () {
        if (busy) return;
        busy = true;
        btn.classList.add('pressed');
        goLive().then(function (res) {
            if (!res || !res.ok) {
                btn.classList.remove('pressed');
                busy = false;
                toast((res && res.error) || 'Launch failed. Please try again.');
                return;
            }
            var target = res.redirect || '/';
            body.classList.add('launching');
            btn.classList.add('gone');
            document.getElementById('headBefore').classList.add('out');
            sleep(1500).then(function () {
                body.classList.add('revealed');
                burst();
                return sleep(1400);
            }).then(function () {
                document.getElementById('headAfter').classList.add('in');
                return sleep(3200);
            }).then(function () {
                document.getElementById('finale').classList.add('go');
                return sleep(1700);
            }).then(function () {
                location.href = target;
            });
        });
    });
})();
</script>
</body>
</html>
