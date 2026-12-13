<?php
declare(strict_types=1);
const I18N_DEFAULT_LANG = 'es';
const I18N_LANG_COOKIE = 'sa_lang';
const I18N_LANG_COOKIE_DAYS = 400;
$GLOBALS['I18N_DICT'] = [];
$GLOBALS['I18N_LANG'] = I18N_DEFAULT_LANG;
function i18n_bootstrap(array $cfg = []): void {
  if (isset($_GET['lang'])) {
    $lang = strtolower(trim((string)$_GET['lang']));
    if (in_array($lang, ['es','en','pt','fr','ar'], true)) {
      $_SESSION['lang'] = $lang;
      if ($lang !== I18N_DEFAULT_LANG) {
        $expire = time() + (I18N_LANG_COOKIE_DAYS * 86400);
        $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
        setcookie(I18N_LANG_COOKIE, $lang, [
          'expires'  => $expire,
          'path'     => '/',
          'secure'   => $secure,
          'httponly' => true,
          'samesite' => 'Lax',
        ]);
      } else {
        $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
        setcookie(I18N_LANG_COOKIE, '', [
          'expires'  => time() - 3600,
          'path'     => '/',
          'secure'   => $secure,
          'httponly' => true,
          'samesite' => 'Lax',
        ]);
      }
    }
  }
  $lang = $_SESSION['lang'] ?? '';
  if ($lang === '' && isset($_COOKIE[I18N_LANG_COOKIE])) {
    $cookieLang = strtolower(trim((string)$_COOKIE[I18N_LANG_COOKIE]));
    if (preg_match('~^[a-z]{2}~', $cookieLang)) {
      $lang = $cookieLang;
      $_SESSION['lang'] = $lang;
    }
  }
  if ($lang === '') {
    $lang = I18N_DEFAULT_LANG;
  }
  i18n_load($lang);
}
function i18n_load(string $lang): void {
  if (!in_array($lang, ['es','en','pt','fr','ar'], true)) $lang = I18N_DEFAULT_LANG;
  $base = __DIR__ . '/lang';
  $target = $base . '/' . $lang . '.php';
  $fallback = $base . '/' . I18N_DEFAULT_LANG . '.php';
  $dictTarget = is_file($target) ? include $target : [];
  $dictDefault = is_file($fallback) ? include $fallback : [];
  $dict = $dictDefault;
  foreach ($dictTarget as $k => $v) {
    $dict[$k] = $v;
  }
  $GLOBALS['I18N_DICT'] = $dict;
  $GLOBALS['I18N_LANG'] = $lang;
}
function __(string $key, array $vars = []): string {
  $dict = $GLOBALS['I18N_DICT'] ?? [];
  $text = $dict[$key] ?? $key;
  if ($vars) {
    foreach ($vars as $k => $v) {
      $text = str_replace('{' . $k . '}', (string)$v, $text);
    }
  }
  return $text;
}
function _p(string $singularKey, string $pluralKey, int $n, array $vars = []): string {
  $key = ($n === 1) ? $singularKey : $pluralKey;
  $vars = ['n' => $n] + $vars;
  return __($key, $vars);
}
function i18n_lang(): string {
  return $GLOBALS['I18N_LANG'] ?? I18N_DEFAULT_LANG;
}