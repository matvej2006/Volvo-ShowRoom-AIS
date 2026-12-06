<?php

declare(strict_types=1);

require_once __DIR__ . '/config/auth.php';

$lang = $_GET['lang'] ?? 'ru';
if (!in_array($lang, ['ru', 'en'], true)) {
    $lang = 'ru';
}

$_SESSION['lang'] = $lang;
setcookie('lang', $lang, [
    'expires'  => time() + 60 * 60 * 24 * 365,
    'path'     => '/',
    'samesite' => 'Lax',
]);

$redirect = (string) ($_GET['redirect'] ?? '');
$base     = app_base();

if (
    $redirect === ''
    || strpos($redirect, '//') === 0
    || strpos($redirect, $base) !== 0
) {
    $redirect = $base;
}

redirect($redirect);
