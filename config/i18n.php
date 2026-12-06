<?php

declare(strict_types=1);

/**
 * Простой i18n: русский — исходный текст страниц, английский — подстановка
 * из lang/en.php через буфер вывода. Язык хранится в сессии и cookie.
 */

function current_lang(): string
{
    static $lang = null;
    if ($lang !== null) {
        return $lang;
    }

    $value = $_SESSION['lang'] ?? $_COOKIE['lang'] ?? 'ru';
    $lang = in_array($value, ['ru', 'en'], true) ? $value : 'ru';

    return $lang;
}

function lang_url(string $lang): string
{
    $redirect = $_SERVER['REQUEST_URI'] ?? '';

    return app_base() . 'lang.php?lang=' . $lang . '&redirect=' . urlencode($redirect);
}

/**
 * Помечает пользовательские данные (имена, комментарии) как непереводимые.
 * Возвращает HTML-экранированную строку, которую буфер вернёт как есть.
 */
function i18n_skip($value): string
{
    $text = (string) ($value ?? '');
    if ($text === '') {
        return '';
    }

    $html = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');

    if (current_lang() === 'ru' || empty($GLOBALS['_i18n_active'])) {
        return $html;
    }

    static $prefix = null;
    if ($prefix === null) {
        $prefix = "\x1A" . bin2hex(random_bytes(8)) . '-';
    }

    if (!isset($GLOBALS['_i18n_protected']) || !is_array($GLOBALS['_i18n_protected'])) {
        $GLOBALS['_i18n_protected'] = [];
    }

    $token = $prefix . count($GLOBALS['_i18n_protected']) . "\x1A";
    $GLOBALS['_i18n_protected'][$token] = $html;

    return $token;
}

function i18n_skip_or($value, string $fallback): string
{
    $text = trim((string) ($value ?? ''));

    return $text !== '' ? i18n_skip($text) : $fallback;
}

function lang_switch_html(string $class = ''): string
{
    $current = current_lang();
    $classes = 'lang-switch' . ($class !== '' ? ' ' . $class : '');

    $html = '<div class="' . htmlspecialchars($classes, ENT_QUOTES, 'UTF-8') . '" aria-label="Language">';
    foreach (['ru' => 'RU', 'en' => 'EN'] as $code => $label) {
        $active = $current === $code ? ' is-active' : '';
        $html .= '<a class="lang-link' . $active . '" href="'
            . htmlspecialchars(lang_url($code), ENT_QUOTES, 'UTF-8') . '">' . $label . '</a>';
    }
    $html .= '</div>';

    return $html;
}

function t(string $text): string
{
    $dict = i18n_dict();

    return $dict[$text] ?? $text;
}

function i18n_dict(): array
{
    static $dict = null;
    if ($dict !== null) {
        return $dict;
    }

    $file = __DIR__ . '/../lang/' . current_lang() . '.php';
    $data = is_file($file) ? require $file : [];

    $dict = is_array($data) ? $data : [];

    return $dict;
}

function i18n_start(): void
{
    static $started = false;
    if ($started || current_lang() === 'ru') {
        return;
    }
    $started = true;

    $dict = i18n_dict();
    if ($dict === []) {
        return;
    }

    $GLOBALS['_i18n_active'] = true;

    ob_start(static function (string $buffer) use ($dict): string {
        $buffer = strtr($buffer, $dict);

        $protected = $GLOBALS['_i18n_protected'] ?? [];
        if (is_array($protected) && $protected !== []) {
            $buffer = strtr($buffer, $protected);
        }

        return $buffer;
    });
}
