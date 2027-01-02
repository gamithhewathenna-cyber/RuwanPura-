<?php
/**
 * Website launch page: a full-screen (16:9) reveal for the launch event.
 *
 * - Full administrators only (same permission as Website Settings).
 * - Available while "Website Launch Mode" is on (Settings → Maintenance).
 * - "Launch Website" turns maintenance mode off (site goes public), switches
 *   launch mode off, lifts the satin off the sapphire and opens the live home page.
 * - "Rehearse" plays the same animation without changing anything.
 *
 * Artwork: assets/images/launch/
 *   plate.jpg  the event image without its heading and button (satin + sapphire)
 *   bg.jpg     the same backdrop with the satin and stone removed
 *   gem.png    the sapphire on its own (transparent), shown once unveiled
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
$img         = BASE_URL . 'assets/images/launch/';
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
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@1,500;1,600&family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">
<?php if ($launchOn): ?>
<link rel="preload" as="image" href="<?= $img ?>plate.jpg">
<link rel="preload" as="image" href="<?= $img ?>gem.png">
<link rel="preload" as="image" href="<?= $img ?>bg.jpg">
<?php endif; ?>
<style>
:root {
    --W: min(100vw, calc(100vh * 16 / 9));   /* stage width: always 16:9, letterboxed */
    --gold: linear-gradient(180deg, #fbe9b0 0%, #e8c374 42%, #c79a45 72%, #a87a2c 100%);
    --gold-text: linear-gradient(180deg, #f9e4a6 0%, #e6bf6c 45%, #c2913c 100%);
}
* { box-sizing: border-box; margin: 0; padding: 0; }
html, body { height: 100%; overflow: hidden; }
body {
    background: #040f33; color: #fff; font-family: 'Poppins', sans-serif;
    -webkit-font-smoothing: antialiased;
}
body.idle { cursor: none; }

.stage {
    position: absolute; left: 50%; top: 50%;
    width: var(--W); height: calc(var(--W) * 9 / 16);
    transform: translate(-50%, -50%); overflow: hidden;
}
.layer { position: absolute; inset: 0; width: 100%; height: 100%; display: block; user-select: none; -webkit-user-drag: none; }

/* ---------- photo layers (positions in % of the 1672 × 941 artwork) ---------- */
#floor {
    position: absolute; left: 0; right: 0; top: 76%; bottom: 0;
    background:
        radial-gradient(34% 30% at 50% 12%, rgba(70, 130, 255, .55), rgba(40, 90, 230, .18) 55%, transparent 75%),
        linear-gradient(180deg, rgba(3, 10, 40, 0) 0%, rgba(3, 10, 40, .55) 30%, rgba(2, 7, 28, .85) 100%);
}
#rays { position: absolute; inset: 0; width: 100%; height: 100%; opacity: 0; transform-origin: 50% 60.8%; filter: blur(calc(var(--W) * .002)); }
#gemGlow {
    position: absolute; left: 50%; top: 60.8%; width: 46%; height: 62%;
    transform: translate(-50%, -50%);
    background: radial-gradient(closest-side, rgba(60, 120, 255, .7), rgba(40, 90, 240, .25) 55%, transparent);
    filter: blur(calc(var(--W) * .01)); opacity: 0;
}
.gem-box { position: absolute; left: 34.39%; top: 41.98%; width: 31.34%; height: 37.83%; }
#gemWrap { transform-origin: 50% 55%; }
#gemWrap img { width: 100%; height: 100%; display: block; }
#reflect {
    position: absolute; left: 34.39%; top: 79.6%; width: 31.34%; height: 20%; overflow: hidden; opacity: 0;
    -webkit-mask-image: linear-gradient(180deg, rgba(0,0,0,.5), transparent 75%);
            mask-image: linear-gradient(180deg, rgba(0,0,0,.5), transparent 75%);
}
#reflect img { width: 100%; height: 189%; display: block; transform: scaleY(-1); transform-origin: 50% 50%; filter: blur(1.5px); }
.sweep {
    position: absolute; inset: 0; opacity: 0; mix-blend-mode: screen;
    background: linear-gradient(105deg, transparent 38%, rgba(255, 255, 255, .6) 50%, transparent 62%) no-repeat;
    background-size: 300% 100%; background-position: 120% 0;
    -webkit-mask: url('<?= $img ?>gem.png') center / 100% 100% no-repeat;
            mask: url('<?= $img ?>gem.png') center / 100% 100% no-repeat;
}
.twinkle {
    position: absolute; width: 9%; aspect-ratio: 1; transform: translate(-50%, -50%) scale(0); opacity: 0;
    background:
        radial-gradient(closest-side, #fff 0%, rgba(255,255,255,.85) 12%, rgba(180,210,255,.0) 60%),
        linear-gradient(90deg, transparent 47%, rgba(255,255,255,.95) 50%, transparent 53%),
        linear-gradient(0deg, transparent 47%, rgba(255,255,255,.95) 50%, transparent 53%);
    mix-blend-mode: screen; pointer-events: none;
}
/* the satin veil (the original image) */
#plate {
    -webkit-mask-image: linear-gradient(to top, transparent 0%, transparent 40%, #000 60%, #000 100%);
            mask-image: linear-gradient(to top, transparent 0%, transparent 40%, #000 60%, #000 100%);
    -webkit-mask-size: 100% 300%; mask-size: 100% 300%;
    -webkit-mask-repeat: no-repeat; mask-repeat: no-repeat;
    -webkit-mask-position: 0 0; mask-position: 0 0;
}
#edge {
    position: absolute; left: -5%; right: -5%; height: 16%; top: 150%; transform: translateY(-50%);
    background: radial-gradient(50% 50% at 50% 50%, rgba(190, 215, 255, .55), rgba(120, 165, 255, .18) 45%, transparent 72%);
    mix-blend-mode: screen; pointer-events: none; opacity: 0;
}

/* ---------- Headings ---------- */
.heading {
    position: absolute; left: 0; right: 0; top: 6.2%;
    text-align: center; pointer-events: none;
    transition: opacity .9s ease, transform 1.2s cubic-bezier(.2,.7,.2,1), filter .9s ease;
}
.heading .small {
    font-weight: 400; font-size: calc(var(--W) * .0318); line-height: 1.25; color: #f6f7fb; letter-spacing: .002em;
}
.heading .big {
    font-family: 'Playfair Display', serif; font-style: italic; font-weight: 500;
    font-size: calc(var(--W) * .066); line-height: 1.12; letter-spacing: -.01em;
    text-shadow: 0 calc(var(--W) * .003) calc(var(--W) * .016) rgba(0, 8, 40, .35);
}
.heading .big .gold {
    background: var(--gold-text); -webkit-background-clip: text; background-clip: text; color: transparent;
    text-shadow: none; padding-right: .08em;
}
.heading .rule {
    width: calc(var(--W) * .061); height: max(1px, calc(var(--W) * .0012));
    margin: calc(var(--W) * .014) auto 0; background: var(--gold);
}
.heading.after { opacity: 0; transform: translateY(calc(var(--W) * .02)); filter: blur(6px); }
.heading.before.out { opacity: 0; transform: translateY(calc(var(--W) * -.02)); filter: blur(6px); }
.heading.after.in { opacity: 1; transform: none; filter: none; }

/* ---------- Launch button ---------- */
.launch-btn {
    position: absolute; left: 50%; top: 88.6%;
    transform: translate(-50%, -50%);
    width: calc(var(--W) * .2775); height: calc(var(--W) * .0526);
    border: 0; border-radius: 999px; cursor: pointer;
    display: flex; align-items: center; justify-content: center; gap: calc(var(--W) * .016);
    padding-left: calc(var(--W) * .012);
    background: var(--gold); color: #0b1430;
    font-family: 'Poppins', sans-serif; font-weight: 500; font-size: calc(var(--W) * .0182);
    box-shadow:
        0 0 0 max(1px, calc(var(--W) * .0008)) rgba(255, 240, 200, .55) inset,
        0 calc(var(--W) * -.003) calc(var(--W) * .006) rgba(120, 80, 20, .35) inset,
        0 calc(var(--W) * .008) calc(var(--W) * .03) rgba(0, 0, 0, .35),
        0 calc(var(--W) * .012) calc(var(--W) * .05) rgba(232, 190, 110, .28);
    transition: transform .25s ease, opacity .7s ease, filter .25s ease;
}
.launch-btn::after {
    content: ''; position: absolute; left: 22%; right: 22%; bottom: -30%; height: 26%;
    background: radial-gradient(50% 50% at 50% 50%, rgba(255, 214, 140, .55), transparent 70%);
    filter: blur(calc(var(--W) * .004)); pointer-events: none;
}
.launch-btn:hover { transform: translate(-50%, -50%) scale(1.03); filter: brightness(1.06); }
.launch-btn:focus-visible { outline: max(2px, calc(var(--W) * .0015)) solid #fff3cf; outline-offset: calc(var(--W) * .004); }
.launch-btn .play {
    width: calc(var(--W) * .0335); height: calc(var(--W) * .0335); border-radius: 50%;
    background: #0b1430; display: grid; place-items: center; flex: none;
}
.launch-btn .play svg { width: 36%; height: 36%; margin-left: 10%; fill: #fff; }
.launch-btn.pressed { transform: translate(-50%, -50%) scale(.96); }
.launch-btn.gone { opacity: 0; transform: translate(-50%, -30%) scale(.92); pointer-events: none; }

/* ---------- Unveiling ---------- */
.launching #plate { animation: unveil 2.8s cubic-bezier(.55, .05, .35, 1) .2s forwards; }
@keyframes unveil {
    to { -webkit-mask-position: 0 100%; mask-position: 0 100%; }
}
.launching #edge { animation: edge 2.8s cubic-bezier(.55, .05, .35, 1) .2s forwards; }
@keyframes edge {
    0%   { top: 150%; opacity: 0; }
    12%  { opacity: 1; }
    85%  { opacity: 1; }
    100% { top: -50%; opacity: 0; }
}
.launching #gemWrap { animation: gemRise 3.6s cubic-bezier(.3, .6, .2, 1) 1.6s forwards; }
@keyframes gemRise {
    0%   { transform: none; filter: brightness(1); }
    45%  { filter: brightness(1.25) saturate(1.1); }
    100% { transform: translateY(-3%) scale(1.07); filter: brightness(1.1) saturate(1.08); }
}
.launching #reflect { animation: fadeIn 1.6s ease 1.8s forwards; }
.launching #gemGlow { animation: glowUp 3s ease 1.4s forwards; }
@keyframes glowUp { 0% { opacity: 0; } 100% { opacity: 1; } }
.launching #rays { animation: raysIn 2.4s ease 2s forwards, spin 50s linear 2s infinite; }
@keyframes raysIn { to { opacity: .38; } }
@keyframes spin   { to { transform: rotate(360deg); } }
@keyframes fadeIn { to { opacity: 1; } }
.revealed .sweep { animation: sweep 3.8s ease-in-out .3s infinite; }
@keyframes sweep {
    0%   { opacity: 0; background-position: 120% 0; }
    15%  { opacity: 1; }
    70%  { opacity: 1; }
    100% { opacity: 0; background-position: -20% 0; }
}
.revealed .twinkle { animation: twinkle 2.6s ease-in-out infinite; }
@keyframes twinkle {
    0%, 100% { opacity: 0; transform: translate(-50%, -50%) scale(0) rotate(0deg); }
    40%, 55% { opacity: 1; transform: translate(-50%, -50%) scale(1) rotate(20deg); }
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
.spark {
    position: absolute; left: 50%; top: 60.8%; border-radius: 50%; pointer-events: none;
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
.off-card h1 { font-family: 'Playfair Display', serif; font-style: italic; font-weight: 500; font-size: 32px; margin-bottom: 12px; }
.off-card p { color: rgba(225, 233, 255, .8); font-size: 14.5px; line-height: 1.7; margin-bottom: 24px; }
.off-card a {
    display: inline-block; padding: 12px 26px; border-radius: 999px; text-decoration: none;
    background: var(--gold); color: #0b1430; font-weight: 500; font-size: 14px; margin: 4px;
}
.off-card a.ghost { background: transparent; color: #e6ecff; border: 1px solid rgba(255, 255, 255, .25); }

@media (prefers-reduced-motion: reduce) {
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
    <img class="layer" src="<?= $img ?>bg.jpg" alt="">
    <div id="floor"></div>
    <svg id="rays" viewBox="0 0 1672 941" preserveAspectRatio="none" aria-hidden="true">
        <defs>
            <linearGradient id="ray" x1="0" y1="0" x2="1" y2="0">
                <stop offset="0" stop-color="#bcd3ff" stop-opacity="0"/>
                <stop offset=".12" stop-color="#d8e5ff" stop-opacity=".5"/>
                <stop offset="1" stop-color="#8fb1ff" stop-opacity="0"/>
            </linearGradient>
        </defs>
        <g id="rayGroup"></g>
    </svg>
    <div id="gemGlow"></div>
    <div id="reflect"><img src="<?= $img ?>gem.png" alt=""></div>
    <div class="gem-box" id="gemWrap">
        <img src="<?= $img ?>gem.png" alt="Blue sapphire">
        <div class="sweep"></div>
        <span class="twinkle" style="left:81%;top:47%;animation-delay:.2s"></span>
        <span class="twinkle" style="left:56%;top:70%;animation-delay:1.1s"></span>
        <span class="twinkle" style="left:17%;top:40%;animation-delay:1.8s"></span>
        <span class="twinkle" style="left:63%;top:27%;animation-delay:.7s"></span>
    </div>
    <img class="layer" id="plate" src="<?= $img ?>plate.jpg" alt="">
    <div id="edge"></div>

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
    var seed = 11, i;
    function rnd() { seed = (seed * 9301 + 49297) % 233280; return seed / 233280; }

    /* light rays from the stone */
    var rays = document.getElementById('rayGroup');
    for (i = 0; i < 18; i++) {
        var ray = document.createElementNS(SVGNS, 'polygon');
        var w = 10 + rnd() * 22, len = 700 + rnd() * 380;
        ray.setAttribute('points', '0,0 ' + len + ',' + (-w) + ' ' + len + ',' + w);
        ray.setAttribute('fill', 'url(#ray)');
        ray.setAttribute('transform', 'translate(836 572) rotate(' + (i * 20 + rnd() * 8).toFixed(1) + ')');
        rays.appendChild(ray);
    }

    /* ambient dust */
    var dust = document.getElementById('dust');
    if (!reduced) for (i = 0; i < 30; i++) {
        var d = document.createElement('i'), s = 1 + rnd() * 2.2;
        d.style.cssText = 'left:' + (6 + rnd() * 88) + '%;top:' + (30 + rnd() * 60) + '%;width:' + s + 'px;height:' + s + 'px;'
            + 'animation-duration:' + (9 + rnd() * 10) + 's;animation-delay:' + (-rnd() * 18) + 's;--o:' + (.2 + rnd() * .45);
        dust.appendChild(d);
    }

    /* controls */
    var body = document.body, idleTimer;
    function wake() { body.classList.remove('idle'); clearTimeout(idleTimer); idleTimer = setTimeout(function () { body.classList.add('idle'); }, 2500); }
    ['mousemove', 'mousedown', 'touchstart', 'keydown'].forEach(function (ev) { document.addEventListener(ev, wake, { passive: true }); });
    wake();
    function toggleFs() {
        if (!document.fullscreenElement) { if (document.documentElement.requestFullscreen) document.documentElement.requestFullscreen(); }
        else if (document.exitFullscreen) { document.exitFullscreen(); }
    }
    document.getElementById('fsBtn').addEventListener('click', toggleFs);
    document.addEventListener('keydown', function (e) { if ((e.key === 'f' || e.key === 'F') && !e.ctrlKey && !e.metaKey) toggleFs(); });
    var rehearsal = /[?&]rehearse=1/.test(location.search);
    if (rehearsal) body.classList.add('rehearsal');
    var rb = document.getElementById('rehearseBtn');
    rb.textContent = rehearsal ? 'End rehearsal' : 'Rehearse';
    rb.addEventListener('click', function () { location.href = ENDPOINT + (rehearsal ? '' : '?rehearse=1'); });

    function toast(msg) { var t = document.getElementById('toast'); t.textContent = msg; t.style.display = 'block'; }

    /* sparks */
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

    /* launch */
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
            sleep(2300).then(function () {
                body.classList.add('revealed');
                burst();
                return sleep(1100);
            }).then(function () {
                document.getElementById('headAfter').classList.add('in');
                return sleep(3400);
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
