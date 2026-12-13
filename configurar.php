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
$errors = [];
$messages = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update'])) {
  $newCfg = $cfg;
  $naan = trim($_POST['naan'] ?? '');
  $shouldersRaw = trim($_POST['shoulders'] ?? '');
  $template = $_POST['template'] ?? $cfg['template'];
  $prefixMode = $_POST['prefix_mode'] ?? $cfg['prefix_mode'];
  $contactEmail = trim($_POST['contact_email'] ?? '');
  $user = trim($_POST['user'] ?? '');
  $pass1 = $_POST['pass1'] ?? '';
  $pass2 = $_POST['pass2'] ?? '';
  $customPrefix = isset($_POST['custom_prefix']) ? trim($_POST['custom_prefix']) : '';
  $customNumberMode = $_POST['custom_number_mode'] ?? 'sequential';
  if ($naan !== '' && !preg_match('~^\d+$~', $naan)) {
    $errors[] = __('config.m2');
  }
  if ($naan !== (string)($cfg['naan']??'')) {
    $db=new PDO('sqlite:'.$cfg['db_path']);
    if ($db->query('SELECT 1 FROM ark_history LIMIT 1')->fetchColumn()) $errors[] = __('config.naan_locked');
  }
  $shoulders = [];
if ($shouldersRaw !== '') {
    $parts = preg_split('/[\s,]+/', $shouldersRaw, -1, PREG_SPLIT_NO_EMPTY);
    foreach ($parts as $sh) {
        $sh = strtolower(trim($sh));
        if (!preg_match(in_array($template,['alphaSeq5cd','numSeq5cd','numRand5cd','opaqueRand7cc'],true)?'~^[a-km-np-z]{1,2}[1-9]$~D':'~^[a-km-z]+[1-9]$~D', $sh)) {
            $errors[] = __('config.m3');
            break;
        }
        $shoulders[] = $sh;
    }
    $shoulders = array_values(array_unique($shoulders));
}
  $templates = ['.eN5','.eN','.zd','.zdek','.rdeedk','.custom','alphaSeq5cd','numSeq5cd','numRand5cd','opaqueRand7cc'];
  if (!in_array($template, $templates, true)) {
    $errors[] = __('config.m4');
  }
if ($template === '.custom') {
  if ($customPrefix === '' || !preg_match('~^[A-Za-z0-9]{1,2}$~', $customPrefix)) {
    $errors[] = __('config.custom_pref_invalido');
  }
  if (!in_array($customNumberMode, ['sequential','random'], true)) {
    $errors[] = __('config.custom_num_modo_invalido');
  }
}
  $prefixModes = ['classic','modern'];
  if (!in_array($prefixMode, $prefixModes, true)) {
    $errors[] = __('config.m5');
  }
  if ($contactEmail === '' || !filter_var($contactEmail, FILTER_VALIDATE_EMAIL)) {
    $errors[] = __('config.m6');
  }
  if ($user === '') {
    $errors[] = __('config.m7');
  }
  if ($pass1 !== '' || $pass2 !== '') {
    if ($pass1 !== $pass2) {
      $errors[] = __('config.m8');
    }
  }
  if (!$errors) {
    $newCfg['naan'] = $naan;
    $newCfg['shoulders'] = $shoulders;
    $newCfg['template'] = $template;
    $newCfg['prefix_mode'] = $prefixMode;
    $newCfg['contact_email'] = $contactEmail;
    $newCfg['user'] = $user;
    $newCfg['custom_prefix'] = $customPrefix;
    $newCfg['custom_number_mode'] = $customNumberMode;
    if ($pass1 !== '') {
      $newCfg['password_hash'] = password_hash($pass1, PASSWORD_DEFAULT);
    }
    $configPath = __DIR__ . '/config.php';
    $code = "<?php\nreturn " . var_export($newCfg, true) . ";\n";
    sa_write_config($configPath, $newCfg);
    $messages[] = __('config.m9');
    $cfg = $newCfg;
  }
}
$naanVal = $cfg['naan'] ?? '';
$shouldersVal = implode(' ', $cfg['shoulders'] ?? []);
$templateVal = $cfg['template'] ?? '.eN5';
$prefixVal = $cfg['prefix_mode'] ?? 'classic';
$contactVal = $cfg['contact_email'] ?? '';
$userVal = $cfg['user'] ?? '';
$customPrefixVal = $cfg['custom_prefix'] ?? '';

$customModeVal   = $cfg['custom_number_mode'] ?? 'sequential';
  $___lang = i18n_lang();
  $___base = strtolower(substr($___lang, 0, 2));
  $___rtl  = in_array($___base, ['ar','he','fa','ur']) ? 'rtl' : 'ltr';
?>
<!doctype html>
  <html lang="<?=htmlspecialchars($___lang, ENT_QUOTES, 'UTF-8')?>" dir="<?=$___rtl?>">
<head>
  <meta charset="utf-8">
  <title>Simple ARK · <?=__('config.title')?></title>
  <?php include __DIR__ . '/theme_head.php'; ?>
  <link rel="icon" href="assets/favicon.ico" type="image/x-icon">
</head>
<body>
  <?php include __DIR__ . '/app_layout_start.php'; ?>
<div class="container">
    <h2><?=__('config.title')?></h2>
    <?php foreach ($messages as $msg): ?>
      <div class="card" style="border-color:#4ade80;background:#dcfce7;color:#166534;">
        <?=htmlspecialchars($msg, ENT_QUOTES, 'UTF-8')?>
      </div>
    <?php endforeach; ?>
    <?php if ($errors): ?>
      <div class="card" style="border-color:#f87171;background:#fee2e2;color:#b91c1c;">
        <b><?=__('config.errores')?></b>
        <ul>
          <?php foreach ($errors as $err): ?>
            <li><?=htmlspecialchars($err, ENT_QUOTES, 'UTF-8')?></li>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php endif; ?>
    <form method="post" class="card" style="margin-bottom:16px;"><?=sa_csrf_field()?>
      <input type="hidden" name="update" value="1">
      <label><?=__('config.naan')?></label>
      <p style="font-size:12px;opacity:.8;margin-top:6px;">
          <?=__('config.naan2')?>
        </p>
      <input type="text" name="naan" value="<?=htmlspecialchars($naanVal, ENT_QUOTES, 'UTF-8')?>" placeholder="ej: 12345">
      <br><br><label><?=__('config.hom')?></label>
            <p style="font-size:12px;opacity:.8;margin-top:6px;">
          <?=__('config.hom2')?>
        </p>
      <input type="text" name="shoulders" value="<?=htmlspecialchars($shouldersVal, ENT_QUOTES, 'UTF-8')?>" placeholder="ej: f5 abc">
      <br><br><label><?=__('config.plant')?></label>
      <select name="template"  class="sa-select">
        <option value=".rdeedk" <?=$templateVal==='.rdeedk'?'selected':''?>><?=__('config.op1')?></option>
        <option value=".eN5" <?=$templateVal==='.eN5'?'selected':''?>><?=__('config.op2')?></option>
        <option value=".eN" <?=$templateVal==='.eN'?'selected':''?>><?=__('config.op3')?></option>
        <option value=".zd" <?=$templateVal==='.zd'?'selected':''?>><?=__('config.op4')?></option>
        <option value=".zdek" <?=$templateVal==='.zdek'?'selected':''?>><?=__('config.op5')?></option>
        <option value=".custom" <?=$templateVal==='.custom'?'selected':''?>><?=__('config.op_custom')?></option>
        <option value="alphaSeq5cd" <?=$templateVal==='alphaSeq5cd'?'selected':''?>><?=__('config.op_api_alpha')?></option>
        <option value="numSeq5cd" <?=$templateVal==='numSeq5cd'?'selected':''?>><?=__('config.op_api_numseq')?></option>
        <option value="numRand5cd" <?=$templateVal==='numRand5cd'?'selected':''?>><?=__('config.op_api_numrand')?></option>
        <option value="opaqueRand7cc" <?=$templateVal==='opaqueRand7cc'?'selected':''?>><?=__('config.op_api_opaque')?></option>
      </select>
            <div class="card" style="margin-top:12px; border-color:#38E2CA; background:#00000; color:#00000;">
        <b><?=__('config.custom_titulo')?></b>
        <p style="margin:6px 0;"><?=__('config.custom_desc')?></p>
        <label><?=__('config.custom_prefijo')?></label>
        <textarea name="custom_prefix" rows="1" maxlength="2" style="width:160px; resize:none; font-family:monospace;"><?=htmlspecialchars($customPrefixVal, ENT_QUOTES, 'UTF-8')?></textarea>
        <br><br><label><?=__('config.custom_modo')?></label>
        <select name="custom_number_mode" class="sa-select">
          <option value="sequential" <?=$customModeVal==='sequential'?'selected':''?>><?=__('config.custom_modo_seq')?></option>
          <option value="random" <?=$customModeVal==='random'?'selected':''?>><?=__('config.custom_modo_rand')?></option>
        </select>
        <p style="font-size:12px;opacity:.8;margin-top:6px;">
          <?=__('config.custom_nota')?>
        </p>
      </div>
      <br><br><label><?=__('config.pref')?></label>
      <select name="prefix_mode"  class="sa-select">
        <option value="modern" <?=$prefixVal==='modern'?'selected':''?>>ark:NAAN/...</option>
        <option value="classic" <?=$prefixVal==='classic'?'selected':''?>>ark:/NAAN/...</option> 
      </select>
      <br><br><label><?=__('config.pubcor')?></label>
      <input type="email" name="contact_email" value="<?=htmlspecialchars($contactVal, ENT_QUOTES, 'UTF-8')?>" required>
      <br><br><label><?=__('login.user')?></label>
      <input type="text" name="user" value="<?=htmlspecialchars($userVal, ENT_QUOTES, 'UTF-8')?>" required>
      <br><br><label><?=__('config.newc')?></label>
      <input type="password" name="pass1">
      <br><br><label><?=__('config.newc2')?></label>
      <input type="password" name="pass2">
      <br><br><p><button><?=__('config.guardar')?></button>
     <a href="reset.php" class="button" style="margin-left:8px; background:none;border:none;color:#000000;cursor:pointer;padding:0; text-decoration:none;"><?=__('config.reset')?></a>
    </p>
    </form>
  </div>
   <?php include __DIR__ . '/app_layout_end.php'; ?>
<?php include 'pie.php'; ?>
</body>
</html>