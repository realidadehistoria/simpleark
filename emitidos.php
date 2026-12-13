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
$pdo = new PDO('sqlite:' . $cfg['db_path']);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$errorOut = null;
function ark_for_copy(string $raw): string {
  $s = trim($raw);
  if ($s === '') return 'ark:';
  if (stripos($s, 'ark:/') === 0) {
    return 'ark:' . substr($s, 5);
  }
  if (stripos($s, 'ark:') === 0) {
    return $s;
  }
  return 'ark:' . ltrim($s, '/');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
  $action = (string)$_POST['action'];
  try {
    if ($action === 'issued_delete') {
      $idDel = trim((string)($_POST['id'] ?? ''));
      if ($idDel !== '') {
        $stmt = $pdo->prepare(
          'DELETE FROM issued
           WHERE id = :id
           AND NOT EXISTS (SELECT 1 FROM bindings WHERE id = :id)'
        );
        $stmt->bindValue(':id', $idDel, PDO::PARAM_STR);
        $stmt->execute();
      }
      header('Location: emitidos.php#list');
      exit;
    }
  } catch (Throwable $e) {
    $errorOut = $e->getMessage();
  }
}
$hasIssued = false;
try {
  $chk = $pdo->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='issued' LIMIT 1");
  $hasIssued = (bool)($chk && $chk->fetchColumn());
} catch (Throwable $e) {
  $hasIssued = false;
}
$issuedRows = [];
if ($hasIssued) {
  try {
    $rs = $pdo->query(
      "SELECT m.id,
              m.created_at,
              CASE WHEN b.id IS NULL THEN 0 ELSE 1 END AS has_binding
       FROM issued m
       LEFT JOIN (SELECT DISTINCT id FROM bindings) b ON b.id = m.id
       ORDER BY m.created_at DESC"
    );
    $issuedRows = $rs ? $rs->fetchAll(PDO::FETCH_ASSOC) : [];
  } catch (Throwable $e) {
    $errorOut = $e->getMessage();
  }
}
$___lang = i18n_lang();
$___base = strtolower(substr($___lang, 0, 2));
$___rtl  = in_array($___base, ['ar','he','fa','ur']) ? 'rtl' : 'ltr';
$pageTitle = __('nav.issued');
if ($pageTitle === 'nav.issued') $pageTitle = 'ARK emitidos';
?>
<!doctype html>
<html lang="<?=htmlspecialchars($___lang, ENT_QUOTES, 'UTF-8')?>" dir="<?=$___rtl?>">
<head>
<meta charset="utf-8">
<title>Simple ARK · <?=htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8')?></title>
<link rel="icon" href="assets/favicon.ico" type="image/x-icon">
<?php include __DIR__ . '/theme_head.php'; ?>
<style>
.mono{font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,"Liberation Mono",monospace;}
.small{font-size:.92em;}
.issued-list table{width:100%;border-collapse:collapse;}
.issued-list th,.issued-list td{padding:6px 8px;border-bottom:1px solid var(--border);}
.actions a,.actions button{background:none;border:none;color:#03c1a7;cursor:pointer;padding:0;}
.actions form{display:inline;}
.actions button[disabled]{color:#9ca3af;cursor:not-allowed;}
.sa-toast{
  position: fixed;
  inset-inline-end: 16px;
  bottom: 16px;
  z-index: 9999;
  display: inline-flex;
  align-items: center;
  gap: 8px;
  padding: 10px 12px;
  border: 1px solid var(--border);
  border-radius: 12px;
  background: #0b1220;
  color: #fff;
  box-shadow: 0 12px 30px rgba(0,0,0,.22);
  opacity: 0;
  transform: translateY(6px);
  pointer-events: none;
  transition: opacity .18s ease, transform .18s ease;
}
.sa-toast.show{
  opacity: 1;
  transform: translateY(0);
}
.sa-toast .mark{
  width: 20px;
  height: 20px;
  border-radius: 999px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  background: #03c1a7;
  color: #00110f;
  font-weight: 700;
  line-height: 1;
}
.sa-toast .txt{
  font-size: .92em;
  white-space: nowrap;
}
</style>
<script>
var __toastTimer = null;
function showToast(ok, msg){
  var el = document.getElementById('saToast');
  if (!el) return;
  el.innerHTML =
    '<span class="mark">' + (ok ? '✓' : '!') + '</span>' +
    '<span class="txt">' + msg + '</span>';
  el.classList.add('show');
  if (__toastTimer) clearTimeout(__toastTimer);
  __toastTimer = setTimeout(function(){
    el.classList.remove('show');
  }, 1000);
}
function toastOk(){
  showToast(true, "<?=htmlspecialchars(__('action.copy_ok'), ENT_QUOTES, 'UTF-8')?>");
}
function toastFail(){
  showToast(false, "<?=htmlspecialchars(__('action.copy_fail'), ENT_QUOTES, 'UTF-8')?>");
}
function copyArk(text){
  if (navigator.clipboard && navigator.clipboard.writeText) {
    navigator.clipboard.writeText(text).then(function(){
      toastOk();
    }).catch(function(){
      fallbackCopy(text);
    });
  } else {
    fallbackCopy(text);
  }
}
function fallbackCopy(text){
  try {
    var ta = document.createElement('textarea');
    ta.value = text;
    ta.setAttribute('readonly', '');
    ta.style.position = 'fixed';
    ta.style.left = '-9999px';
    document.body.appendChild(ta);
    ta.select();
    var ok = document.execCommand('copy');
    document.body.removeChild(ta);
    if (ok) toastOk();
    else toastFail();
  } catch(e){
    toastFail();
  }
}
function goBind(id){
  try { localStorage.setItem('sa_bind_id', id); } catch(e) {}
  window.location.href = 'vinculos.php#bind';
  return false;
}
</script>
</head>
<body>
<a id="top"></a>
<?php include __DIR__ . '/app_layout_start.php'; ?>
<div class="container">
<h2><?=htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8')?></h2>
<?php if ($errorOut): ?>
<div class="card" style="border-color:#f87171;background:#fee2e2;color:#b91c1c;">
<b><?=__('common.error')?>:</b> <?=htmlspecialchars($errorOut, ENT_QUOTES, 'UTF-8')?>
</div>
<?php endif; ?>
<div class="card">
<p class="small"><?=__('issued.note')?></p>
</div>
<div class="card" id="list">
<div class="issued-list">
<h4 class="small"><?=__('issued.list_title')?> (<?=count($issuedRows)?>)</h4>
<?php if (!$hasIssued): ?>
<p class="small" style="color:#666;"><?=__('arks.no_issued_table')?></p>
<p class="small" style="color:#666;"><?=__('arks.no_issued_table_detail')?></p>
<?php elseif (!$issuedRows): ?>
<p class="small" style="color:#666;"><?=__('arks.none')?></p>
<?php else: ?>
<table>
<thead>
<tr>
<th style="text-align:left;"><?=__('arks.col_ark')?></th>
<th style="text-align:left;width:200px;"><?=__('arks.col_created')?></th>
<th style="text-align:center;width:240px;"><?=__('arks.actions')?></th>
</tr>
</thead>
<tbody>
<?php foreach ($issuedRows as $row): ?>
<?php
  $id = (string)$row['id'];
  $created = (string)$row['created_at'];
  $hasBinding = ((int)$row['has_binding'] === 1);
  $copyText = ark_for_copy($id);
?>
<tr>
<td class="mono"><?=htmlspecialchars($id, ENT_QUOTES, 'UTF-8')?></td>
<td class="small"><?=htmlspecialchars($created, ENT_QUOTES, 'UTF-8')?></td>
<td class="actions" style="text-align:center;">
  <a href="#list" data-ark="<?=htmlspecialchars($copyText, ENT_QUOTES, 'UTF-8')?>" onclick="copyArk(this.dataset.ark); return false;"><?=__('action.copy')?></a>
  &nbsp;|&nbsp;
  <a href="vinculos.php#bind" data-ark="<?=htmlspecialchars($id, ENT_QUOTES, 'UTF-8')?>" onclick="return goBind(this.dataset.ark);"><?=__('action.bind')?></a>
  &nbsp;|&nbsp;
  <a href="erc.php?id=<?=rawurlencode($id)?>"><?=htmlspecialchars(__('erc.title'), ENT_QUOTES, 'UTF-8')?></a>
  &nbsp;|&nbsp;
  <form method="post" action="emitidos.php#list" onsubmit="return confirm('<?=__('action.confirmar')?>');"><?=sa_csrf_field()?>
    <input type="hidden" name="action" value="issued_delete">
    <input type="hidden" name="id" value="<?=htmlspecialchars($id, ENT_QUOTES, 'UTF-8')?>">
    <button style="color:#000000;" <?=$hasBinding ? 'disabled' : ''?>><?=__('action.delete')?></button>
  </form>
</td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
<?php endif; ?>
</div>
</div>
</div>
<?php include __DIR__ . '/app_layout_end.php'; ?>
<?php include 'pie.php'; ?>
<div id="saToast" class="sa-toast" role="status" aria-live="polite" aria-atomic="true"></div>
</body>
</html>