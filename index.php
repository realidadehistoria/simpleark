<?php
declare(strict_types=1);
require_once __DIR__ . '/class/admin_security.php';
sa_admin_session();
if (!file_exists(__DIR__ . '/installed.flag')) {
  header('Location: install.php');
  exit;
}
$cfg = include __DIR__ . '/config.php';
require __DIR__ . '/i18n.php';
i18n_bootstrap($cfg);
if (isset($_POST['logout'])) {
  session_destroy();
  header('Location: index.php');
  exit;
}
$loginError = '';
if (!isset($_SESSION['user']) && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])) {
  $user = trim($_POST['user'] ?? '');
  $pass = $_POST['pass'] ?? '';
  if ($user === $cfg['user'] && password_verify($pass, $cfg['password_hash'])) {
    session_regenerate_id(true);
    $_SESSION['user'] = $user;
    header('Location: index.php');
    exit;
  } else {
    $loginError = __('login.error');
  }
}
$___lang = i18n_lang();
$___base = strtolower(substr($___lang, 0, 2));
$___rtl = in_array($___base, ['ar','he','fa','ur']) ? 'rtl' : 'ltr';
if (!isset($_SESSION['user'])) {
?>
<!doctype html>
<html lang="<?=htmlspecialchars($___lang, ENT_QUOTES, 'UTF-8')?>" dir="<?=$___rtl?>">
<head>
<meta charset="utf-8">
<title>Simple ARK · <?=__('login.title')?></title>
<link rel="icon" href="assets/favicon.ico" type="image/x-icon">
<?php include __DIR__ . '/theme_head.php'; ?>
</head>
<body>
<header>
<h1><img src="assets/logo.svg" class="sa-logo-light" alt="Logo">
<img src="assets/logo-dark.svg" class="sa-logo-dark" alt="Logo"></h1>
<?php include 'navleng.php'; ?>
</header>
<div class="container">
<h2><?=__('login.title')?></h2>
<?php if ($loginError): ?>
<div class="card" style="border-color:#f87171;background:#fee2e2;color:#b91c1c;">
<?=htmlspecialchars($loginError, ENT_QUOTES, 'UTF-8')?>
</div>
<?php endif; ?>
<form method="post" class="card"><?=sa_csrf_field()?>
<input type="hidden" name="login" value="1">
<label><?=__('login.user')?></label>
<input type="text" name="user" required>
<label><?=__('login.pass')?></label>
<input type="password" name="pass" required>
<p><button><?=__('login.enter')?></button></p>
</form>
</div>
<?php include 'pie.php'; ?>
</body>
</html>
<?php
exit;
}
require __DIR__ . '/class/simpleark.php';
$minter = new SimpleArk($cfg);
$mintOut = null;
$errorOut = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
  $action = (string)$_POST['action'];
  try {
    if ($action === 'mint') {
      $count = max(1, min(30, (int) ($_POST['count'] ?? 1)));
      $cfg2 = $cfg;
      $cfg2['shoulder']='';
      if (array_key_exists('shoulder', $_POST)) {
        $cfg2['shoulder'] = trim((string)$_POST['shoulder']);
        if ($cfg2['shoulder'] !== '' && !in_array($cfg2['shoulder'], $cfg['shoulders'] ?? [], true)) throw new InvalidArgumentException('Invalid local shoulder.');
      }
      $tmpMinter = new SimpleArk($cfg2);
      $mintOut = $tmpMinter->mint($count);
    }
  } catch (Throwable $e) {
    $errorOut = $e->getMessage();
  }
}
$shoulders = $cfg['shoulders'] ?? [];
?>
<!doctype html>
<html lang="<?=htmlspecialchars($___lang, ENT_QUOTES, 'UTF-8')?>" dir="<?=$___rtl?>">
<head>
<meta charset="utf-8">
<title>Simple ARK · <?=__('panel.title')?></title>
<link rel="icon" href="assets/favicon.ico" type="image/x-icon">
<?php include __DIR__ . '/theme_head.php'; ?>
<style>
.mono{font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,"Liberation Mono",monospace;}
</style>
</head>
<body>
<a id="top"></a>
<?php include __DIR__ . '/app_layout_start.php'; ?>
<div class="container">
<h2><?=__('panel.title')?></h2>
<?php if ($errorOut): ?>
<div class="card" style="border-color:#f87171;background:#fee2e2;color:#b91c1c;">
<b><?=__('')?>Error:</b> <?=htmlspecialchars($errorOut, ENT_QUOTES, 'UTF-8')?>
</div>
<?php endif; ?>
<div class="card" id="mint">
<h3><?=__('mint.title')?></h3>
<p style="font-size:12px;opacity:.8;margin-top:6px;"><?=__('mint.desc')?></p>
<form method="post" action="index.php#mint"><?=sa_csrf_field()?>
<input type="hidden" name="action" value="mint">
<label><?=__('mint.count')?></label>
<input
  type="number"
  name="count"
  value="1"
  min="1"
  max="30"
  step="1"
  required
  oninput="this.setCustomValidity('')"
  oninvalid=""
>
<?php if ($shoulders): ?>
<br><br>
<label><?=__('mint.shoulder')?></label>
<select name="shoulder" class="sa-select">
  <option value="" selected><?=__('mint.shoulder_none')?></option>
  <?php foreach ($shoulders as $sh): ?>
    <option value="<?=htmlspecialchars($sh, ENT_QUOTES, 'UTF-8')?>"><?=htmlspecialchars($sh, ENT_QUOTES, 'UTF-8')?></option>
  <?php endforeach; ?>
</select>
<?php endif; ?>
<br><br>
<p><button><?=__('mint.generate')?></button></p>
</form>
<?php if ($mintOut): ?>
<pre class="mono"><?=htmlspecialchars(json_encode(['ids' => $mintOut], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8')?></pre>
<?php endif; ?>
</div>
</div>
<?php include __DIR__ . '/app_layout_end.php'; ?>
<?php include 'pie.php'; ?>
</body>
</html>