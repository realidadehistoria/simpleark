<?php
declare(strict_types=1);
require_once __DIR__ . '/class/admin_security.php';
sa_admin_session();
if(!is_file(__DIR__.'/installed.flag')){header('Location: install.php');exit;}
$cfg=include __DIR__.'/config.php';
require __DIR__.'/i18n.php';i18n_bootstrap($cfg);
if(!isset($_SESSION['user'])){header('Location: index.php');exit;}
require __DIR__.'/class/simpleark.php';
$service=new SimpleArk($cfg);
header('Cache-Control: no-store, private, max-age=0');
header('Pragma: no-cache');
if(!isset($_SESSION['sa_api_csrf']))$_SESSION['sa_api_csrf']=bin2hex(random_bytes(24));
if(($_SERVER['REQUEST_METHOD']??'')==='POST'){
 if(!is_string($_POST['csrf']??null)||!hash_equals($_SESSION['sa_api_csrf'],$_POST['csrf'])){http_response_code(403);exit;}
 try {
 $action=$_POST['action']??'';
 if($action==='rotate') $_SESSION['sa_api_show_once']=$service->apiRotateToken();
 elseif($action==='create_client') $_SESSION['sa_api_show_once']=$service->apiCreateClient((string)($_POST['name']??''),(string)($_POST['mode']??''));
 elseif($action==='rotate_client'||$action==='revoke_client') $_SESSION['sa_api_show_once']=$service->apiChangeClient((string)($_POST['client']??''),$action==='rotate_client');
 elseif($action==='revoke_legacy') $service->apiRevokeLegacy();
 elseif($action==='assign_existing') $service->apiAssignExisting((string)($_POST['client']??''),(string)($_POST['arks']??''));
 $_SESSION['sa_api_csrf']=bin2hex(random_bytes(24));
 }catch(Throwable $e){$_SESSION['sa_api_error']=$e->getMessage();}
 header('Location: token_api.php',true,303);exit;
}
$token=$_SESSION['sa_api_show_once']??null;unset($_SESSION['sa_api_show_once']);
$error=$_SESSION['sa_api_error']??null;unset($_SESSION['sa_api_error']);
$clients=$service->apiClients();
function sa_api_form_fields(): string{return sa_csrf_field().'<input type="hidden" name="csrf" value="'.htmlspecialchars($_SESSION['sa_api_csrf'],ENT_QUOTES,'UTF-8').'">';}
// A configured canonical base takes precedence; otherwise use the validated local host.
$canonical=rtrim((string)($cfg['public_base_url']??''),'/');
if($canonical!==''&&!preg_match('~^https://[A-Za-z0-9.:-]+(?:/[A-Za-z0-9._\~/%-]*)?$~D',$canonical))$canonical='';
if($canonical===''){
 $host=(string)($_SERVER['HTTP_HOST']??'');$server=(string)($_SERVER['SERVER_NAME']??'');
 $pattern='~^(?:[a-zA-Z0-9-]+\.)*[a-zA-Z0-9-]+(?::[0-9]{1,5})?$~D';
 if(!preg_match($pattern,$host)) $host='';
 if(preg_match($pattern,$server) && $server!=='' && strcasecmp(explode(':',$host)[0],$server)!==0) $host=$server;
 if($host==='')$host=preg_match($pattern,$server)?$server:'';
 $https=(!empty($_SERVER['HTTPS'])&&strtolower((string)$_SERVER['HTTPS'])!=='off')||($_SERVER['SERVER_PORT']??'')==='443'||strtolower((string)($_SERVER['REQUEST_SCHEME']??''))==='https';
 $dir=rtrim(str_replace('\\','/',dirname((string)($_SERVER['SCRIPT_NAME']??'/token_api.php'))),'/');
 $canonical=$host!==''?($https?'https://':'http://').$host.($dir==='.'?'':$dir):'';
}
$url=$canonical!==''?$canonical.'/api/index.php':'';
$lang=i18n_lang();$rtl=in_array(substr($lang,0,2),['ar','fa','he','ur'])?'rtl':'ltr';
?>
<!doctype html><html lang="<?=htmlspecialchars($lang,ENT_QUOTES,'UTF-8')?>" dir="<?=$rtl?>"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Simple ARK · <?=htmlspecialchars(__('api.title'),ENT_QUOTES,'UTF-8')?></title>
<?php include __DIR__.'/theme_head.php'; ?><link rel="icon" href="assets/favicon.ico">
</head><body><?php include __DIR__.'/app_layout_start.php'; ?>
<div class="container"><h2><?=htmlspecialchars(__('api.title'),ENT_QUOTES,'UTF-8')?></h2>
<div class="card"><h3><?=htmlspecialchars(__('api.endpoint'),ENT_QUOTES,'UTF-8')?></h3>
<p><?=htmlspecialchars(__('api.endpoint.help'),ENT_QUOTES,'UTF-8')?></p>
<div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
<input id="sa-api-endpoint" type="url" readonly value="<?=htmlspecialchars($url,ENT_QUOTES,'UTF-8')?>" aria-label="<?=htmlspecialchars(__('api.endpoint'),ENT_QUOTES,'UTF-8')?>" style="flex:1 1 360px;min-width:0;width:100%;" onclick="this.select()">
<script>
// Use the public address shown in the editor's browser, including the installation subdirectory.
// This avoids exposing a server-internal hostname when PHP runs behind a reverse proxy.
(function () {
  var field = document.getElementById('sa-api-endpoint');
  if (!field) return;
  try {
    field.value = new URL('api/index.php', window.location.href).href;
  } catch (e) {
    // Preserve the server-generated address when the browser cannot resolve the URL.
  }
})();
</script>
<button type="button" onclick="(function(){var el=document.getElementById('sa-api-endpoint');if(navigator.clipboard&&navigator.clipboard.writeText){navigator.clipboard.writeText(el.value).catch(function(){el.focus();el.select();document.execCommand('copy');});}else{el.focus();el.select();document.execCommand('copy');}})()"><?=htmlspecialchars(__('api.endpoint.copy'),ENT_QUOTES,'UTF-8')?></button>
</div>
<?php if($url===''): ?><noscript><p><?=htmlspecialchars(__('api.endpoint.unavailable'),ENT_QUOTES,'UTF-8')?></p></noscript><?php endif; ?>
<p><?=htmlspecialchars(($service->apiHasToken()||count(array_filter($clients,static fn($c)=>$c['active'])))?__('api.active'):__('api.inactive'),ENT_QUOTES,'UTF-8')?></p>
</div>
<?php if(is_string($token)): ?><div class="card"><h3><?=htmlspecialchars(__('api.token.new'),ENT_QUOTES,'UTF-8')?></h3>
<input id="sa-new-api-token" type="text" readonly value="<?=htmlspecialchars($token,ENT_QUOTES,'UTF-8')?>" style="width:100%;font-family:monospace" onclick="this.select()">
<p><?=htmlspecialchars(__('api.token.warning'),ENT_QUOTES,'UTF-8')?></p>
<button type="button" onclick="navigator.clipboard.writeText(document.getElementById('sa-new-api-token').value)"><?=htmlspecialchars(__('api.copy'),ENT_QUOTES,'UTF-8')?></button>
</div><?php endif; ?>
<?php if($error): ?><p role="alert"><?=htmlspecialchars($error,ENT_QUOTES,'UTF-8')?></p><?php endif; ?>
<div class="card"><h3><?=__('api.clients')?></h3>
<form method="post"><?=sa_api_form_fields()?><input type="hidden" name="action" value="create_client">
<label><?=__('api.client_name')?></label><input name="name" maxlength="100" required>
<label><?=__('api.client_mode')?></label><select name="mode"><option value="mint"><?=__('api.mode_mint')?></option><option value="resolve"><?=__('api.mode_resolve')?></option></select>
<button><?=__('api.create')?></button></form>
<?php foreach($clients as $client): ?>
<p><strong><?=htmlspecialchars($client['name'],ENT_QUOTES,'UTF-8')?></strong> · <?=__($client['mode']==='mint'?'api.mode_mint':'api.mode_resolve')?> · <?=__($client['active']?'api.active':'api.inactive')?></p>
<form method="post"><?=sa_api_form_fields()?><input type="hidden" name="client" value="<?=htmlspecialchars($client['id'],ENT_QUOTES,'UTF-8')?>"><button name="action" value="rotate_client"><?=__('api.rotate_client')?></button> <button name="action" value="revoke_client"><?=__('api.revoke_client')?></button></form>
<?php endforeach; ?></div>
<?php if($clients): ?><div class="card"><h3><?=__('api.assign_existing')?></h3><p><?=__('api.assign_help')?></p><form method="post"><?=sa_api_form_fields()?><input type="hidden" name="action" value="assign_existing"><select name="client"><?php foreach($clients as $client): ?><option value="<?=htmlspecialchars($client['id'],ENT_QUOTES,'UTF-8')?>"><?=htmlspecialchars($client['name'],ENT_QUOTES,'UTF-8')?></option><?php endforeach; ?></select><textarea name="arks" rows="5" required></textarea><button><?=__('api.assign_existing')?></button></form></div><?php endif; ?>
<?php if($service->apiHasToken()): ?><div class="card"><h3><?=__('api.legacy')?></h3><p><?=__('api.rotate.warning')?></p><form method="post"><?=sa_api_form_fields()?><button name="action" value="rotate"><?=__('api.rotate_client')?></button> <button name="action" value="revoke_legacy"><?=__('api.revoke_client')?></button></form></div><?php endif; ?>
</div><?php include __DIR__.'/app_layout_end.php';include __DIR__.'/pie.php'; ?></body></html>
