<?php
declare(strict_types=1);
$cfgPath = dirname(__DIR__) . '/config.php';
$cfg = is_file($cfgPath) ? include $cfgPath : [];
require dirname(__DIR__) . '/i18n.php';
i18n_bootstrap($cfg);
require dirname(__DIR__) . '/class/resolution.php';

function sa_base_url(): string {
  $script = $_SERVER['SCRIPT_NAME'] ?? '';
  $root = rtrim(dirname(dirname($script)), '/');
  return $root === '' ? '/' : $root;
}

function send_redirect(string $url): void {
  header('Cache-Control: no-store');
  header('X-Content-Type-Options: nosniff');
  header('Location: ' . $url, true, 302);
  echo "<!doctype html><meta charset='utf-8'><p>" .
    htmlspecialchars(__('resolver.redirecting_to'), ENT_QUOTES, 'UTF-8') .
    " <a href='" . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . "'>" .
    htmlspecialchars($url, ENT_QUOTES, 'UTF-8') .
    "</a>…</p>";
  exit;
}

function not_found(string $ark, string $contact): void {
  http_response_code(404);
  header('Cache-Control: no-store');
  $arkSafe = htmlspecialchars($ark, ENT_QUOTES, 'UTF-8');
  $contactSafe = htmlspecialchars($contact, ENT_QUOTES, 'UTF-8');
  $baseUrl = sa_base_url();
  $logo = $baseUrl . '/assets/logo.svg';
  $css = $baseUrl . '/assets/style.css';
  $icon = $baseUrl . '/assets/favicon.ico';
  $___lang = i18n_lang();
  $___base = strtolower(substr($___lang, 0, 2));
  $___rtl = in_array($___base, ['ar','he','fa','ur']) ? 'rtl' : 'ltr';
  ?>
  <!doctype html>
  <html lang="<?=htmlspecialchars($___lang, ENT_QUOTES, 'UTF-8')?>" dir="<?=$___rtl?>">
  <head>
    <meta charset="utf-8">
    <title><?=htmlspecialchars(__('app.name'), ENT_QUOTES, 'UTF-8')?> · <?=htmlspecialchars(__('resolver.notfound_title'), ENT_QUOTES, 'UTF-8')?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="<?=$icon?>" type="image/x-icon">
    <?php $saStylesheetHref = $css; include dirname(__DIR__) . '/theme_head.php'; ?>
    <style>
      .wrap{max-width:840px;margin:48px auto;padding:0 20px;text-align:center;}
      .brand { display:flex; align-items:center; justify-content:center; gap:12px; }
      h1{font-size:32px;line-height:1.0;margin:0;}
      .logo{width:236px;height:45px;display:block;flex:0 0 auto;}
      :root{--err:#ef4444;--err-ink:#7f1d1d;}
      .pill{display:inline-flex; align-items:center; gap:10px;padding:8px 14px;border-radius:999px;font-weight:700;font-size:16px;border:1px solid rgba(239,68,68,.35); background:rgba(239,68,68,.08); color:var(--err-ink);}
      .dot{ width:12px; height:12px; border-radius:50%; background:var(--err); box-shadow:0 0 0 4px rgba(239,68,68,.18); }
      p.msg{font-size:16px;line-height:1.8;margin:18px 0;color:var(--text);}
      .code{background:#111827;color:#fff;padding:2px 6px;border-radius:6px;}
      footer{margin-top:28px;color:var(--muted);font-size:12px;}
      footer a{color:var(--muted);text-decoration:none;}
      footer a:hover{text-decoration:underline;}
      .lang-switch--floating{position: fixed;top: calc(8px + env(safe-area-inset-top));inset-inline-start: calc(8px + env(safe-area-inset-left));z-index: 1000;}
    </style>
  </head>
  <body>
    <div class="wrap">
      <div class="lang-switch--floating"><?php include dirname(__DIR__) . '/navleng.php'; ?></div>
      <div class="brand">
        <h1><img src="<?=$logo?>" alt="<?=htmlspecialchars(__('app.name'), ENT_QUOTES, 'UTF-8')?> logo" class="logo sa-logo-light">
        <img src="<?=htmlspecialchars(str_replace('/logo.svg', '/logo-dark.svg', $logo), ENT_QUOTES, 'UTF-8')?>" alt="<?=htmlspecialchars(__('app.name'), ENT_QUOTES, 'UTF-8')?> logo" class="logo sa-logo-dark"></h1>
        <span class="pill" aria-label="<?=htmlspecialchars(__('resolver.badge_nf_aria'), ENT_QUOTES, 'UTF-8')?>">
          <span class="dot" aria-hidden="true"></span>
          <?=htmlspecialchars(__('resolver.badge_nf'), ENT_QUOTES, 'UTF-8')?>
        </span>
      </div>
      <br><br><br>
      <h1 style="display:block; margin-top:18px;">
        <strong><?=htmlspecialchars(__('resolver.notfound_title'), ENT_QUOTES, 'UTF-8')?></strong>
        <span class="code">&nbsp;<?=$arkSafe?>&nbsp;</span>
      </h1>
      <br><br><br><br>
      <p class="msg"><?=htmlspecialchars(__('resolver.notfound_msg'), ENT_QUOTES, 'UTF-8')?></p>

      <?php if ($contactSafe): ?>
        <p class="msg"><?=__('resolver.notfound_contact')?></p>
        <p>
          <a style="background:none;border:none;color:#03c1a7;cursor:pointer;padding:0;"
             href="mailto:<?=$contactSafe?>"><?=$contactSafe?></a>
        </p>
      <?php endif; ?>
    </div>
    <?php include dirname(__DIR__) . '/pie.php'; ?>
  </body>
  </html>
  <?php
  exit;
}

function canonicalize_ark(string $id, string $mode): string {
  $id = trim($id);
  if ($mode === 'modern') {
    if (strpos($id, 'ark:/') === 0) $id = 'ark:' . substr($id, 5);
  } else {
    if (strpos($id, 'ark:') === 0 && strpos($id, 'ark:/') !== 0) $id = 'ark:/' . substr($id, 4);
  }
  return $id;
}

// PHP already decodes query parameters; decode raw URL paths only once.
$ark = '';
if (isset($_GET['ark'])) {
  $ark = is_string($_GET['ark']) ? $_GET['ark'] : 'ark:';
} elseif (isset($_GET['naan'], $_GET['name'])) {
  $ark = is_string($_GET['naan']) && is_string($_GET['name']) ? 'ark:'.$_GET['naan'].'/'.$_GET['name'] : 'ark:';
} else {
  $pathInfo = (string)($_SERVER['PATH_INFO'] ?? '');
  if ($pathInfo !== '') {
    $ark = rawurldecode(ltrim($pathInfo, '/'));
  } else {
    $reqPath = explode('?', (string)($_SERVER['REQUEST_URI'] ?? ''), 2)[0];
    $scriptName = (string)($_SERVER['SCRIPT_NAME'] ?? '');
    $scriptDir = rtrim(dirname($scriptName), '/');
    if ($reqPath !== $scriptName && $reqPath !== $scriptDir && $reqPath !== $scriptDir.'/') {
      if ($scriptName !== '' && strpos($reqPath, $scriptName.'/') === 0) {
        $ark = rawurldecode(substr($reqPath, strlen($scriptName)+1));
      } elseif ($scriptDir !== '' && strpos($reqPath, $scriptDir.'/') === 0) {
        $ark = rawurldecode(substr($reqPath, strlen($scriptDir)+1));
      }
    }
  }
}

if ($ark === '') {
  http_response_code(400);
  $baseUrl = sa_base_url();
  $logo = $baseUrl . '/assets/logo.svg';
  $css = $baseUrl . '/assets/style.css';
  $icon = $baseUrl . '/assets/favicon.ico';

  $___lang = i18n_lang();
  $___base = strtolower(substr($___lang, 0, 2));
  $___rtl = in_array($___base, ['ar','he','fa','ur']) ? 'rtl' : 'ltr';
  ?>
  <!doctype html>
  <html lang="<?=htmlspecialchars($___lang, ENT_QUOTES, 'UTF-8')?>" dir="<?=$___rtl?>">
  <head>
    <meta charset="utf-8">
    <title><?=htmlspecialchars(__('app.name'), ENT_QUOTES, 'UTF-8')?> · <?=htmlspecialchars(__('resolver.info_title'), ENT_QUOTES, 'UTF-8')?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="<?=$icon?>" type="image/x-icon">
    <?php $saStylesheetHref = $css; include dirname(__DIR__) . '/theme_head.php'; ?>
    <style>
      .wrap{max-width:840px;margin:48px auto;padding:0 20px;text-align:center;}
      .brand{margin-bottom:20px;}
      h1{font-size:32px;line-height:1.2;margin:0;display:inline-flex; align-items:center; gap:12px; white-space:nowrap;}
      .logo{width:400px;display:block;flex:0 0 auto;}
      p.msg{font-size:16px;line-height:1.8;margin:18px 0;color:var(--text);}
      footer{margin-top:28px;color:var(--muted);font-size:12px;}
      footer a{color:var(--muted);text-decoration:none;}
      footer a:hover{text-decoration:underline;}
      .code{background:#111827;color:#fff;padding:2px 6px;border-radius:6px;}
      .lang-switch--floating{position: fixed;top: calc(8px + env(safe-area-inset-top));inset-inline-start: calc(8px + env(safe-area-inset-left));z-index: 1000;}
    </style>
  </head>
  <body>
    <div class="wrap">
      <div class="lang-switch--floating"><?php include dirname(__DIR__) . '/navleng.php'; ?></div>
      <br><br><div class="brand">
        <h1><img src="<?=$logo?>" alt="<?=htmlspecialchars(__('app.name'), ENT_QUOTES, 'UTF-8')?> logo" class="logo sa-logo-light">
        <img src="<?=htmlspecialchars(str_replace('/logo.svg', '/logo-dark.svg', $logo), ENT_QUOTES, 'UTF-8')?>" alt="<?=htmlspecialchars(__('app.name'), ENT_QUOTES, 'UTF-8')?> logo" class="logo sa-logo-dark"></h1>
      </div>
      <br><br>
      <p class="msg"><?=sprintf(__('resolver.info_msg_1'), '<code>/simpleark/resolver/</code>', '<code>/simpleark/</code>')?></p>
      <p class="msg"><?=__('resolver.info_msg_2')?></p>
    </div>
    <?php include dirname(__DIR__) . '/pie.php'; ?>
  </body>
  </html>
  <?php
  exit;
}

$arkDecoded = canonicalize_ark($ark, $cfg['prefix_mode'] ?? 'classic');
if(preg_match('~^[0-9]+/~',$arkDecoded))$arkDecoded=canonicalize_ark('ark:'.$arkDecoded,$cfg['prefix_mode']??'classic');
if(!preg_match('~^ark:/?([0-9]+)/([^\s\x00-\x1f\x7f?#]{1,2048})$~D',$arkDecoded,$parts)||$parts[1]!==trim((string)($cfg['naan']??'')))not_found($arkDecoded,$cfg['contact_email']??'');
if(strcasecmp($parts[2],'status')===0)send_redirect(rtrim(sa_base_url(),'/').'/servicestatus.php');
try {
  $dbPath=(string)($cfg['db_path']??'');
  if($dbPath===''||!is_file($dbPath))throw new RuntimeException('Registry unavailable.');
  $registry=new SaResolutionRegistry(new PDO('sqlite:'.$dbPath));
  $details=null;
  $target=$registry->resolve($arkDecoded,ArkQualifierResolver::requestQuery(),$parts[1],$details);
  if($details!==null){
    if(in_array($details['operation']??null,['erc','erc-support'],true)) {
      require_once dirname(__DIR__).'/class/ArkErc.php';
      $policy=null;
      if($details['operation']==='erc-support') {
        require_once dirname(__DIR__).'/class/ArkNaanPolicy.php';
        $policy=ArkNaanPolicy::lookup($details['ark'],$dbPath);
      }
      http_response_code(200);header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');header('Content-Type: text/plain; charset=UTF-8');
      echo ArkErc::describeManual($details['erc']??[],$details['ark']).($policy===null?'':ArkErc::support($policy))."\n";exit;
    }
    // The autonomous registry has no editorial model; return only explicitly registered evidence.
    http_response_code(!empty($details['unsupported'])?501:200);
    header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');header('Content-Type: application/json; charset=UTF-8');
    echo json_encode($details,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE);exit;
  }
  if($target!==''&&!SaResolution::selfTarget($target,(string)($_SERVER['HTTP_HOST']??''),(string)($_SERVER['SCRIPT_NAME']??'')))send_redirect($target);
} catch(Throwable $e) {
  // An unavailable registry must never be mistaken for an absent identifier.
  error_log('[Simple ARK resolver] '.get_class($e).' code='.(int)$e->getCode());
  http_response_code(503);header('Retry-After: 5');header('Cache-Control: no-store');header('Content-Type: text/plain; charset=utf-8');
  exit('Service temporarily unavailable.');
}
not_found($arkDecoded,$cfg['contact_email']??'');
