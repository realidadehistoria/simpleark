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
require __DIR__ . '/class/simpleark.php';
$minter = new SimpleArk($cfg);
$id   = (string) ($_GET['id']   ?? $_POST['id']   ?? '');
$elem = (string) ($_GET['elem'] ?? $_POST['elem_old'] ?? '');
if ($id === '' || $elem === '') {
  header('Location: list.php');
  exit;
}
$currentValue = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $value   = (string) ($_POST['value'] ?? '');
  $elemOld = (string) ($_POST['elem_old'] ?? '');
  $elemNew = trim((string) ($_POST['elem_new'] ?? ''));
  if ($elemNew === '') {
    $elemNew = $elemOld;
  }
  if ($elemNew !== $elemOld) {
    $minter->bind($id, $elemNew, $value, 'set');
    $minter->bind($id, $elemOld, null, 'delete');
  } else {
    $minter->bind($id, $elemOld, $value, 'set');
  }
  header('Location: list.php');
  exit;
} else {
  $bindings = $minter->fetch($id);
  $currentValue = $bindings[$elem] ?? '';
}
  $___lang = i18n_lang();
  $___base = strtolower(substr($___lang, 0, 2));
  $___rtl  = in_array($___base, ['ar','he','fa','ur']) ? 'rtl' : 'ltr';
?>
<!doctype html>
  <html lang="<?=htmlspecialchars($___lang, ENT_QUOTES, 'UTF-8')?>" dir="<?=$___rtl?>">
<head>
  <meta charset="utf-8">
  <title>Simple ARK · <?=__('edit.title')?></title>
  <?php include __DIR__ . '/theme_head.php'; ?>
  <link rel="icon" href="assets/favicon.ico" type="image/x-icon">
  <style>
    .mono { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, "Liberation Mono", monospace; }
    .w100 { width: 100%; }
  </style>
</head>
<body>
  <?php include __DIR__ . '/app_layout_start.php'; ?>
<div class="container">
    <h2><?=__('edit.title')?></h2>
    <p><?=__('edit.p')?></p>
    <div class="card">
      <form method="post"><?=sa_csrf_field()?>
        <p><strong><?=__('edit.id')?></strong>
          <input type="text" class="mono" value="<?=htmlspecialchars($id, ENT_QUOTES, 'UTF-8')?>" readonly>
        </p>
        <p><label><strong><?=__('edit.elem')?></strong></label><br>
          <input type="text" name="elem_new" class="mono w100"
                 value="<?=htmlspecialchars($elem, ENT_QUOTES, 'UTF-8')?>"
                 placeholder="Ej.: myGoto, locations, etc." required>
        </p>
        <p><label><strong><?=__('edit.value')?></strong></label><br>
          <input type="text" name="value" class="w100"
                 value="<?=htmlspecialchars($currentValue, ENT_QUOTES, 'UTF-8')?>"
                 required>
        </p>
        <input type="hidden" name="id" value="<?=htmlspecialchars($id, ENT_QUOTES, 'UTF-8')?>">
        <input type="hidden" name="elem_old" value="<?=htmlspecialchars($elem, ENT_QUOTES, 'UTF-8')?>">
        <p><button><?=__('edit.save')?></button>
           <a href="list.php" class="button" style="margin-left:8px; background:none;border:none;color:#000000;cursor:pointer;padding:0; text-decoration:none;"><?=__('edit.cancel')?></a>
        </p>
      </form>
    </div>
  </div>
   <?php include __DIR__ . '/app_layout_end.php'; ?>
<?php include 'pie.php'; ?>
</body>
</html>