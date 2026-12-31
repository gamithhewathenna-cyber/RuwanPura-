<?php
/**
 * Draws the built-in CAPTCHA image for a form (see includes/captcha.php).
 * Allowed through maintenance mode so the admin login form keeps working.
 */
require_once __DIR__ . '/includes/captcha.php';

captcha_render_image($_GET['f'] ?? 'form', !empty($_GET['new']));
