<?php
declare(strict_types=1);
if (!isset($_GET['lang'])) {
    header('Location: ' . $_SERVER['PHP_SELF'] . '?lang=en');
    exit;
}
$cfgPath = __DIR__ . '/config.php';
$cfg = is_file($cfgPath) ? include $cfgPath : [];
require __DIR__ . '/i18n.php';
i18n_bootstrap($cfg);

// Build the public URL from the current HTTP request and script directory.
function sa_status_root_url(): string {
    $host = trim((string)($_SERVER['HTTP_HOST'] ?? ''));
    $fallback = trim((string)($_SERVER['SERVER_NAME'] ?? ''));
    $domainLabel = '[a-zA-Z0-9](?:[a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?';
    $hostPattern = '~^(?:' . $domainLabel . '(?:\.' . $domainLabel . ')*|\[[0-9a-fA-F:.]+\])(?::[0-9]{1,5})?$~D';
    if (!preg_match($hostPattern, $host)) {
        $host = preg_match($hostPattern, $fallback) ? $fallback : '';
    }
    if ($host === '') return '';

    $https = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
        || strtolower((string)($_SERVER['REQUEST_SCHEME'] ?? '')) === 'https'
        || (string)($_SERVER['SERVER_PORT'] ?? '') === '443';
    $script = (string)($_SERVER['SCRIPT_NAME'] ?? '/servicestatus.php');
    $dir = rtrim(str_replace('\\', '/', dirname($script)), '/');
    if ($dir === '.' || $dir === '/') $dir = '';
    return ($https ? 'https://' : 'http://') . $host . $dir;
}

$rootUrl = sa_status_root_url();
$resolverUrl = $rootUrl !== '' ? $rootUrl . '/resolver/index.php/' : '';
$naan = trim((string)($cfg['naan'] ?? ''));
$hasNaan = (bool)preg_match('~^[0-9]+$~D', $naan);
$displayNaan = $hasNaan ? $naan : 'NAAN';
$testName = 'status';
$modernArk = 'ark:' . $displayNaan . '/' . $testName;
$classicArk = 'ark:/' . $displayNaan . '/' . $testName;
$testArk = (($cfg['prefix_mode'] ?? 'classic') === 'modern') ? $modernArk : $classicArk;
$email = htmlspecialchars($cfg['contact_email'] ?? '', ENT_QUOTES, 'UTF-8');
$tz    = date_default_timezone_get();
$now   = date('Y-m-d H:i:s');
$___lang = i18n_lang();
$___base = strtolower(substr($___lang, 0, 2));
$___rtl  = in_array($___base, ['ar','he','fa','ur']) ? 'rtl' : 'ltr';
?>
<!doctype html>
  <html lang="<?=htmlspecialchars($___lang, ENT_QUOTES, 'UTF-8')?>" dir="<?=$___rtl?>">
<head>
  <meta charset="utf-8">
  <title>Simple ARK · <?=__('serv.title')?></title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <?php include __DIR__ . '/theme_head.php'; ?>
  <link rel="icon" href="assets/favicon.ico" type="image/x-icon">
  <style>
    :root{
      --ok:#53b17f;
      --ok-ink:#175c3b;
      --ink:#1f2937;
      --muted:#6b7280;
      --chip-bg:#eef6f1;
    }
    .hero{
      background: var(--card-bg);
      border:1px solid var(--border);
      border-radius:12px;
      padding:32px;
      margin:32px auto;
    }
    .hero-title {
      display: flex;
      align-items: center;
      gap: 12px;      
      margin: 0 0 12px 0;
      font-size: 28px;
      line-height: 1.2;
    }
    .hero-title .logo {
        width: 236px;
        height: 45px;   
    }
    .pill{
      display:inline-flex; align-items:center; gap:10px;
      background: var(--chip-bg); color: var(--ok-ink);
      border:1px solid rgba(83,177,127,.35);
      border-radius:999px; padding:8px 14px; font-weight:700; font-size:16px;
    }
    .dot{ width:12px; height:12px; border-radius:50%; background:var(--ok); box-shadow:0 0 0 4px rgba(83,177,127,.18); }
    .hero-sub{ color:var(--muted); font-size:15px; margin:8px 0 0 0; }
    .layout{
      display:grid; gap:24px; grid-template-columns: 1fr;
    }
    @media (min-width: 900px){
      .layout{ grid-template-columns: 2fr 1fr; }
    }
    .section{
      background: var(--card-bg);
      border:1px solid var(--border);
      border-radius:12px;
      padding:24px;
    }
    .section h2{
      margin:0 0 12px 0; font-size:22px;
    }
    .endpoint{
      display:block;
      padding:16px; margin:12px 0;
      border:1px dashed var(--border); border-radius:10px;
      background:#f8fafc;
    }
    .endpoint strong{ display:block; font-size:16px; margin-bottom:6px; }
    .endpoint .hint{ color:var(--muted); font-size:14px; margin-bottom:8px; }
    code.big{
      display:block; background:#111827; color:#fff;
      padding:12px 14px; font-size:14px; overflow:auto;
    }
    .contact{
      font-size:16px;
    }
    .small{ color:var(--muted); font-size:14px; }
    footer{
      margin-top:24px;
    }
    .lang-switch--floating{
      position: fixed;
      top: calc(8px + env(safe-area-inset-top));
      inset-inline-start: calc(8px + env(safe-area-inset-left));
      z-index: 1000;
    }
  </style>
</head>
<body> 
  <div class="container">
    <div class="lang-switch--floating"><?php include 'navleng.php'; ?></div>
      <div class="hero"> 
        <h1 class="hero-title"><img src="assets/logo.svg" alt="Logo" class="logo sa-logo-light">
<img src="assets/logo-dark.svg" alt="Logo" class="logo sa-logo-dark"> · <?=__('serv.title')?>
        <span class="pill"><span class="dot"></span> <?=__('serv.oper')?></span>
        </h1>
        <p class="hero-sub"><?=__('serv.operp2')?></p>
        <br><p class="hero-sub"><?=__('serv.operp')?></p>
        <p class="small"><?=__('serv.horario')?><strong><?=$tz?></strong> • <strong><?=$now?></strong></p>
      </div>
      <div class="layout">
        <section class="section">
          <h2><?=__('res.urlst')?></h2>
          <div class="endpoint">
            <strong><?=__('res.urldec')?></strong>
            <p style="font-size:12px;opacity:.8;margin-top:6px;"><?=__('res.urldecp')?></p>
            <?php if ($resolverUrl !== ''): ?>
              <code class="big"><?=htmlspecialchars($resolverUrl, ENT_QUOTES, 'UTF-8')?></code>
            <?php else: ?>
              <p class="small"><?=__('serv.url.unavailable')?></p>
            <?php endif; ?>
            <p class="small"><?=__('serv.pubid.note')?></p>
          </div>
          <h2><?=__('serv.test.title')?></h2>
          <div class="endpoint">
            <strong><?=__('serv.test.name')?></strong>
            <code class="big"><?=htmlspecialchars($testArk, ENT_QUOTES, 'UTF-8')?></code>
          </div>
        </section>
      <aside class="section">    
            <h2>HTTP</h2>
            <p class="small"><?=__('serv.noenc')?></p>
        <hr />
        <h2 style="margin-top:24px;"><?=__('serv.notas')?></h2>
        <ul class="small">
          <li><?=__('serv.ms1')?></li>
          <li><?=__('serv.ms2')?></li>
        </ul>
        <hr />      
        <h2 style="margin-top:24px;"><?=__('serv.contacto')?></h2>
        <?php if ($email): ?>
          <p class="contact"><?=__('serv.contp')?>
            <a style="background:none;border:none;color:#03c1a7;cursor:pointer;padding:0;" href="mailto:<?=$email?>"><?=$email?></a>
          </p>
        <?php else: ?>
          <p class="contact"><?=__('serv.sincont')?></p>
        <?php endif; ?>
            <hr />
        <p style="margin-top:24px;" class="small"><?=__('serv.resp')?></p>
      </aside>
    </div>
  </div>
  <?php include 'pie.php'; ?>
</body>
</html>
