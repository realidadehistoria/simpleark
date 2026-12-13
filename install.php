<?php
declare(strict_types=1);
require_once __DIR__ . '/class/admin_security.php';
sa_admin_session();
$flagFile   = __DIR__ . '/installed.flag';
$configPath = __DIR__ . '/config.php';
require __DIR__ . '/i18n.php';
i18n_bootstrap();

if (file_exists($flagFile)) {
  $___lang = i18n_lang();
  $___base = strtolower(substr($___lang, 0, 2));
  $___rtl  = in_array($___base, ['ar','he','fa','ur']) ? 'rtl' : 'ltr';
  ?>
  <!doctype html>
  <html lang="<?=htmlspecialchars($___lang, ENT_QUOTES, 'UTF-8')?>" dir="<?=$___rtl?>">
  <head>
    <meta charset="utf-8">
    <title>Simple ARK · <?=__('install.title')?></title>
    <?php include __DIR__ . '/theme_head.php'; ?>
    <link rel="icon" href="assets/favicon.ico" type="image/x-icon">
  </head>
  <body>
    <header>
      <h1><img src="assets/logo.svg" class="sa-logo-light" alt="Logo">
<img src="assets/logo-dark.svg" class="sa-logo-dark" alt="Logo"></h1>
      <?php include 'navleng.php'; ?>
    </header>
    <div class="container">
      <h2><?=__('install.already_title')?></h2>
      <p><?=__('install.already_desc')?></p>
      <p><a href="index.php"><?=__('install.go_home')?></a></p>
    </div>
    <?php include 'pie.php'; ?>
  </body>
  </html>
  <?php
  exit;
}

$cfg = is_file($configPath) ? include $configPath : [];
if (!is_array($cfg)) $cfg = [];

$errors = [];
$done   = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $user         = trim($_POST['user'] ?? '');
  $pass         = $_POST['pass'] ?? '';
  $pass2        = $_POST['pass2'] ?? '';
  $contactEmail = trim($_POST['contact_email'] ?? '');

  if ($user === '') {
    $errors[] = __('install.err.user_required');
  }
  if ($pass === '') {
    $errors[] = __('install.err.pass_required');
  }
  if ($pass !== '' && $pass !== $pass2) {
    $errors[] = __('install.err.pass_mismatch');
  }
  if ($contactEmail === '' || !filter_var($contactEmail, FILTER_VALIDATE_EMAIL)) {
    $errors[] = __('install.err.email_invalid');
  }

  if (!$errors) {
 
    $dbPath     = $cfg['db_path'] ?? (dirname(rtrim((string)($_SERVER['DOCUMENT_ROOT'] ?? __DIR__), '/\\')) . '/.simpleark-' . substr(hash('sha256',__DIR__),0,16) . '/simpleark.sqlite');
    $storageDir = dirname($dbPath);
    if (!is_dir($storageDir)) {
      if (!mkdir($storageDir, 0700, true)) throw new RuntimeException('Unable to create private storage outside document root.');
    }
    $pdo = new PDO('sqlite:' . $dbPath);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    @chmod($dbPath,0600);
    $pdo->exec('PRAGMA journal_mode=WAL');
    $pdo->exec('CREATE TABLE IF NOT EXISTS state(key TEXT PRIMARY KEY, value TEXT)');
    $pdo->exec('CREATE TABLE IF NOT EXISTS issued(id TEXT PRIMARY KEY, created_at TEXT)');
    $pdo->exec('CREATE TABLE IF NOT EXISTS bindings(id TEXT, elem TEXT, val TEXT, PRIMARY KEY(id, elem))');
    $pdo->exec('CREATE TABLE IF NOT EXISTS holds(id TEXT PRIMARY KEY)');
    require_once __DIR__.'/class/ArkErcStore.php';
    ArkErcStore::ensure($pdo);
    $stmt = $pdo->prepare('INSERT OR IGNORE INTO state(key,value) VALUES("counter","0")');
    $stmt->execute();

    $hash       = password_hash($pass, PASSWORD_DEFAULT);
    $currentCfg = is_file($configPath) ? include $configPath : [];
    if (!is_array($currentCfg)) $currentCfg = [];
  
    $currentCfg['user']           = $user;
    $currentCfg['password_hash']  = $hash;
    $currentCfg['contact_email']  = $contactEmail;

    if (empty($currentCfg['db_path'])) {
      $currentCfg['db_path'] = $dbPath;
    }
    $code = "<?php\nreturn " . var_export($currentCfg, true) . ";\n";
    sa_write_config($configPath, $currentCfg);
    file_put_contents($flagFile, "installed on " . date('c'));
    $done = true;
  }
}
$___lang = i18n_lang();
$___base = strtolower(substr($___lang, 0, 2));
$___rtl  = in_array($___base, ['ar','he','fa','ur']) ? 'rtl' : 'ltr';
?>
<!doctype html>
<html lang="<?=htmlspecialchars($___lang, ENT_QUOTES, 'UTF-8')?>" dir="<?=$___rtl?>">
<head>
  <meta charset="utf-8">
  <title>Simple ARK · <?=__('install.title')?></title>
  <?php include __DIR__ . '/theme_head.php'; ?>
  <link rel="icon" href="assets/favicon.ico" type="image/x-icon">
</head>
<body>
  <header>
    <h1><img src="assets/logo.svg" class="sa-logo-light" alt="Logo">
<img src="assets/logo-dark.svg" class="sa-logo-dark" alt="Logo"></h1>
    <?php include 'navleng.php'; ?>
  </header>
  <div class="container">
    <h2><?=__('install.title')?></h2>
    <p><?=__('install.intro')?></p>

    <?php if ($errors): ?>
      <div class="card" style="border-color:#f87171;background:#fee2e2;color:#b91c1c;">
        <b><?=__('install.errors_found')?></b>
        <ul>
          <?php foreach ($errors as $e): ?>
            <li><?=htmlspecialchars($e, ENT_QUOTES, 'UTF-8')?></li>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php endif; ?>

    <?php if ($done): ?>
      <div class="card" style="border-color:#4ade80;background:#dcfce7;color:#166534;">
        <p><strong><?=__('install.done_title')?></strong></p>
        <p><?=__('install.done_desc')?></p>
        <p><a href="index.php"><?=__('install.go_home')?></a></p>
      </div>
    <?php else: ?>
      <form method="post" class="card"><?=sa_csrf_field()?>
        <label><?=__('install.user_label')?></label>
        <input type="text" name="user" value="<?=htmlspecialchars($_POST['user'] ?? '', ENT_QUOTES, 'UTF-8')?>" required>

        <label><?=__('install.pass_label')?></label>
        <input type="password" name="pass" required>

        <label><?=__('install.pass2_label')?></label>
        <input type="password" name="pass2" required>

        <label><?=__('install.email_label')?></label>
        <input type="email" name="contact_email" value="<?=htmlspecialchars($_POST['contact_email'] ?? '', ENT_QUOTES, 'UTF-8')?>" required>

        <p><button><?=__('install.cta_install')?></button></p>
      </form>
    <?php endif; ?>
  </div>
  <?php include 'pie.php'; ?>
</body>
</html>
