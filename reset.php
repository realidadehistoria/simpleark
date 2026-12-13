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
if (!isset($_SESSION['user'])) {
  header('Location: index.php');
  exit;
}
$dbPath = $cfg['db_path'] ?? (__DIR__ . '/simpleark.sqlite');
$dbPath = (string)$dbPath;
$errorOut = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['do_reset']) && $_POST['do_reset'] === '1') {
  // Resetting a live WAL database can invalidate the common registry and reuse ARKs.
  $errorOut = __('reset.offline_required');

}

  $___lang = i18n_lang();
  $___base = strtolower(substr($___lang, 0, 2));
  $___rtl  = in_array($___base, ['ar','he','fa','ur']) ? 'rtl' : 'ltr';
?>
<!doctype html>
  <html lang="<?=htmlspecialchars($___lang, ENT_QUOTES, 'UTF-8')?>" dir="<?=$___rtl?>">
<head>
  <meta charset="utf-8">
  <title>Simple ARK · <?=__('reset.title')?></title>
  <link rel="icon" href="assets/favicon.ico" type="image/x-icon">
  <?php include __DIR__ . '/theme_head.php'; ?>
  <style>
    .danger { border-color:#f87171;background:#fee2e2;color:#7f1d1d; }
    .muted { color:#555; }
    .mono  { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, "Liberation Mono", monospace; }
  </style>
</head>
<body>
  <?php include __DIR__ . '/app_layout_start.php'; ?>
<div class="container">
    <h2><?=__('reset.title')?></h2>
    <?php if ($errorOut): ?>
      <div class="card danger">
        <strong>Error:</strong> <?=htmlspecialchars($errorOut, ENT_QUOTES, 'UTF-8')?>
      </div>
    <?php endif; ?>

    <div class="card">
      <h3><?=__('reset.adv')?></h3>
      <p class="muted"><?=__('reset.ap')?></p>
      <ul>
        <li><?=__('reset.or1a')?><span class="mono"><?=htmlspecialchars(basename($dbPath), ENT_QUOTES, 'UTF-8')?></span> <?=__('reset.or1b')?><span class="mono">.YYYYMMDD_HHMMSS.old</span>.</li>
        <li><?=__('reset.or2')?></li>
        <li><?=__('reset.or3')?></li>
      </ul>
      <p>
        <?=__('reset.q')?><br>
       <?=__('reset.q2')?><br>
        <span class="mono"><?=htmlspecialchars(basename($dbPath), ENT_QUOTES, 'UTF-8')?>.YYYYMMDD_HHMMSS.old</span>
      </p>

      <h4><?=__('reset.co')?></h4>
      <ol>
        <li><?=__('reset.co1')?></li>
        <li><?=__('reset.co2')?><span class="mono"><?=htmlspecialchars(basename($dbPath), ENT_QUOTES, 'UTF-8')?></span>.</li>
        <li><?=__('reset.co4')?><span class="mono"><?=htmlspecialchars(basename($dbPath), ENT_QUOTES, 'UTF-8')?></span> <?=__('reset.co5')?><span class="mono"><?=htmlspecialchars(basename($dbPath), ENT_QUOTES, 'UTF-8')?></span>.</li>
        <li><?=__('reset.co3')?><br>
          <span class="mono"><?=htmlspecialchars(basename($dbPath), ENT_QUOTES, 'UTF-8')?>.20250101_120000.old</span> → <span class="mono"><?=htmlspecialchars(basename($dbPath), ENT_QUOTES, 'UTF-8')?></span>
        </li>
        
        <li><?=__('reset.co6')?></li>
      </ol>
      <p class="muted"><?=__('reset.nota')?></p>

      <h4><?=__('reset.pos')?></h4>
      <ul>
        <li><?=__('reset.pos1')?></li>
        <li><?=__('reset.pos2')?></li>
        <li><?=__('reset.pos3')?></li>
      </ul>

      <form method="post" onsubmit="return confirm('<?=__('reset.confi')?>');"><?=sa_csrf_field()?>
        <input type="hidden" name="do_reset" value="1">
        <p><button style="background:#b91c1c;color:#fff;border:none;padding:8px 12px;border-radius:6px;"><?=__('reset.but')?></button></p>
      </form>
    </div>
  </div>
   <?php include __DIR__ . '/app_layout_end.php'; ?>
<?php include 'pie.php'; ?>
</body>
</html>
