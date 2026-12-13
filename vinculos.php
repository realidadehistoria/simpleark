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
$bindOut = null;
$fetchOut = null;
$errorOut = null;
$importOut = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
  $action = (string)$_POST['action'];
  try {
    if ($action === 'bind') {
      $id = trim((string) ($_POST['id'] ?? ''));
      $elem = trim((string) ($_POST['element'] ?? ''));
      $value = isset($_POST['value']) ? (string) $_POST['value'] : null;
      $mode = strtolower((string) ($_POST['mode'] ?? 'set'));
      $ok = $minter->bind($id, $elem, $value, $mode);
      $bindOut = ['ok' => $ok];
    } elseif ($action === 'fetch') {
      $id = trim((string) ($_POST['id'] ?? ''));
      $fetchOut = $minter->fetch($id);
    } elseif ($action === 'import_tsv') {
      if (!isset($_FILES['tsv'])) {
        throw new RuntimeException('No se recibió el archivo TSV.');
      }
      $f = $_FILES['tsv'];
      if (!is_array($f) || !isset($f['error'])) {
        throw new RuntimeException('Archivo inválido.');
      }
      if ((int)$f['error'] !== UPLOAD_ERR_OK) {
        $map = [
          UPLOAD_ERR_INI_SIZE   => 'El archivo excede el tamaño permitido por el servidor.',
          UPLOAD_ERR_FORM_SIZE  => 'El archivo excede el tamaño permitido por el formulario.',
          UPLOAD_ERR_PARTIAL    => 'El archivo se subió parcialmente.',
          UPLOAD_ERR_NO_FILE    => 'No se subió ningún archivo.',
          UPLOAD_ERR_NO_TMP_DIR => 'Falta el directorio temporal del servidor.',
          UPLOAD_ERR_CANT_WRITE => 'No se pudo escribir el archivo en disco.',
          UPLOAD_ERR_EXTENSION  => 'La carga fue detenida por una extensión de PHP.',
        ];
        $errCode = (int)$f['error'];
        $msg = $map[$errCode] ?? ('Error de carga (código ' . $errCode . ').');
        throw new RuntimeException($msg);
      }
      $size = (int)($f['size'] ?? 0);
      if ($size <= 0) {
        throw new RuntimeException('El archivo está vacío.');
      }
      if ($size > 10 * 1024 * 1024) {
        throw new RuntimeException('Archivo demasiado grande (máx 10 MB).');
      }
      $tmp = (string)($f['tmp_name'] ?? '');
      if ($tmp === '' || !is_uploaded_file($tmp)) {
        throw new RuntimeException('No se pudo validar la carga del archivo.');
      }
      $dest = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR
            . 'sa_pasarela_' . bin2hex(random_bytes(8)) . '.tsv';
      if (!move_uploaded_file($tmp, $dest)) {
        throw new RuntimeException('No se pudo mover el archivo subido a un temporal seguro.');
      }

      $stats = [
        'total' => 0,
        'ok' => 0,
        'inserted' => 0,
        'updated' => 0,
        'skipped' => 0,
        'errors' => [],
      ];

      $h = null;
      try {
        $h = fopen($dest, 'rb');
        if (!$h) {
          throw new RuntimeException('No se pudo abrir el archivo subido.');
        }

        // Preparar statements (upsert manual, compatible con SQLite antiguo)
        $stmtIssued = $pdo->prepare("INSERT OR IGNORE INTO issued (id, created_at) VALUES (:id, datetime('now'))");
        $stmtExists = $pdo->prepare('SELECT 1 FROM bindings WHERE id = :id AND elem = :elem LIMIT 1');
        $stmtIns = $pdo->prepare('INSERT INTO bindings (id, elem, val) VALUES (:id, :elem, :val)');
        $stmtUpd = $pdo->prepare('UPDATE bindings SET val = :val WHERE id = :id AND elem = :elem');

        $pdo->beginTransaction();

        $lineNo = 0;
        while (($line = fgets($h)) !== false) {
          $lineNo++;
          $raw = rtrim($line, "\r\n");
          if (trim($raw) === '') { $stats['skipped']++; continue; }
          $trimLeft = ltrim($raw);
          if ($trimLeft !== '' && $trimLeft[0] === '#') { $stats['skipped']++; continue; }

          $cols = explode("\t", $raw);
          if (count($cols) < 2) {
            $stats['total']++;
            if (count($stats['errors']) < 30) $stats['errors'][] = ['line' => $lineNo, 'error' => 'Fila inválida: se esperan columnas separadas por TAB.', 'raw' => $raw];
            continue;
          }

          $id = trim((string)$cols[0]);
          $id = preg_replace('/^\xEF\xBB\xBF/', '', $id); // BOM UTF-8
          $elem = 'z OJS';
          $url = '';

          if (count($cols) === 2) {
            $url = trim((string)$cols[1]);
          } else {
            $elemTmp = trim((string)$cols[1]);
            if ($elemTmp !== '') $elem = $elemTmp;
            $url = trim((string)implode("\t", array_slice($cols, 2)));
          }

          $stats['total']++;

          if ($id === '' || stripos($id, 'ark:') !== 0) {
            if (count($stats['errors']) < 30) $stats['errors'][] = ['line' => $lineNo, 'error' => 'ARK inválido o vacío.', 'raw' => $raw];
            continue;
          }
          if ($url === '') {
            if (count($stats['errors']) < 30) $stats['errors'][] = ['line' => $lineNo, 'error' => 'URL vacía.', 'raw' => $raw];
            continue;
          }
          if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            if (count($stats['errors']) < 30) $stats['errors'][] = ['line' => $lineNo, 'error' => 'URL inválida.', 'raw' => $raw];
            continue;
          }
          $scheme = strtolower((string)parse_url($url, PHP_URL_SCHEME));
          if (!in_array($scheme, ['http', 'https'], true)) {
            if (count($stats['errors']) < 30) $stats['errors'][] = ['line' => $lineNo, 'error' => 'La URL debe ser http(s).', 'raw' => $raw];
            continue;
          }
          if (trim($elem) === '') $elem = 'z OJS';

          // Asegurar registro en "issued" (para mantener consistencia del panel)
          $stmtIssued->execute([':id' => $id]);

          // Si existe, actualizar; si no, insertar. (No crea duplicados.)
          $stmtExists->execute([':id' => $id, ':elem' => $elem]);
          $exists = (bool)$stmtExists->fetchColumn();
          if ($exists) {
            $stmtUpd->execute([':id' => $id, ':elem' => $elem, ':val' => $url]);
            $stats['updated']++;
          } else {
            $stmtIns->execute([':id' => $id, ':elem' => $elem, ':val' => $url]);
            $stats['inserted']++;
          }

          $stats['ok']++;
        }

        $pdo->commit();
      } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
      } finally {
        if (is_resource($h)) fclose($h);
        // Eliminar el archivo temporal (no se retiene)
        if (isset($dest) && is_string($dest) && $dest !== '') @unlink($dest);
      }

      $importOut = $stats;
    } elseif ($action === 'issued_delete') {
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
      header('Location: vinculos.php#unbound');
      exit;
    }
  } catch (Throwable $e) {
    $errorOut = $e->getMessage();
  }
}
$unboundArks = [];
try {
  $rs = $pdo->query(
    "SELECT m.id
     FROM issued m
     LEFT JOIN bindings b ON b.id = m.id
     WHERE b.id IS NULL
     ORDER BY m.created_at DESC
     LIMIT 200"
  );
  $unboundArks = $rs ? $rs->fetchAll(PDO::FETCH_COLUMN, 0) : [];
} catch (Throwable $e) {
}
$___lang = i18n_lang();
$___base = strtolower(substr($___lang, 0, 2));
$___rtl = in_array($___base, ['ar','he','fa','ur']) ? 'rtl' : 'ltr';
$navBindings = __('nav.bindings');
if ($navBindings === 'nav.bindings') $navBindings = 'Resolver por vínculos';
$pageTitle = __('nav.bindings');
if ($pageTitle === 'nav.bindings') $pageTitle = 'Resolver por vínculos';
$pasTitle = __('pasarela.title');
if ($pasTitle === 'pasarela.title') $pasTitle = 'Importar vínculaciones desde OJS';
$pasDesc = __('pasarela.desc');
if ($pasDesc === 'pasarela.desc') $pasDesc = 'Importe múltiples vinculaciones desde un archivo TSV descargado desde el módulo Simple ARK (PubId) en OJS. El archivo se lee y se elimina inmediatamente.';
$pasFile = __('pasarela.file');
if ($pasFile === 'pasarela.file') $pasFile = 'Archivo TSV';
$pasFmt = __('pasarela.format');
if ($pasFmt === 'pasarela.format') $pasFmt = "Esta opción está disponible solo para usuarios del módulo Simple ARK (PubId) en OJS. Si tiene el módulo instalado revise la galería de módulos instalados, en la sección Módulos de Identificador Público, encuentre su módulo instalado, entre a ajustes. En ajustes, al final encontrará un botón para descargar vinculaciones. Ese archivo es el que aquí debe cargar.";
$pasBtn = __('pasarela.btn');
if ($pasBtn === 'pasarela.btn') $pasBtn = 'Importar vinculaciones';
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
.unbound-list table{width:100%;border-collapse:collapse;}
.unbound-list th,.unbound-list td{padding:6px 8px;border-bottom:1px solid var(--border);}
.actions a,.actions button{background:none;border:none;color:#03c1a7;cursor:pointer;padding:0;}
.actions form{display:inline;}
</style>
<script>
function vincularArk(id){
  var el = document.querySelector('form[action*="#bind"] input[name="id"], form[action$="#bind"] input[name="id"], form input[name="id"]');
  if (el) { el.value = id; el.focus(); }
  location.hash = 'bind';
}
</script>
<script>
(function(){
  try {
    var id = localStorage.getItem('sa_bind_id');
    if (id) {
      localStorage.removeItem('sa_bind_id');
      window.addEventListener('DOMContentLoaded', function(){
        vincularArk(id);
      });
    }
  } catch(e) {}
})();
</script>
</head>
<body>
<a id="top"></a>
<?php include __DIR__ . '/app_layout_start.php'; ?>
<div class="container">
<h2><?=htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8')?></h2>
<?php if ($errorOut): ?>
<div class="card" style="border-color:#f87171;background:#fee2e2;color:#b91c1c;">
<b><?=__('')?>Error:</b> <?=htmlspecialchars($errorOut, ENT_QUOTES, 'UTF-8')?>
</div>
<?php endif; ?>
<div class="card" id="pasarela">
<h3><?=htmlspecialchars($pasTitle, ENT_QUOTES, 'UTF-8')?></h3>
<p class="small"><?=htmlspecialchars($pasDesc, ENT_QUOTES, 'UTF-8')?></p>
<form method="post" action="vinculos.php#pasarela" enctype="multipart/form-data"><?=sa_csrf_field()?>
<input type="hidden" name="action" value="import_tsv">
<label><?=htmlspecialchars($pasFile, ENT_QUOTES, 'UTF-8')?></label>
<input type="file" name="tsv" accept=".tsv,text/tab-separated-values,text/plain" required>
<p class="small mono" style="color:#666;"><?=htmlspecialchars($pasFmt, ENT_QUOTES, 'UTF-8')?></p>
<p><button><?=htmlspecialchars($pasBtn, ENT_QUOTES, 'UTF-8')?></button></p>
</form>
<?php if ($importOut): ?>
<pre class="mono"><?=htmlspecialchars(json_encode($importOut, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8')?></pre>
<?php endif; ?>
</div>
<div class="card" id="bind">
<h3><?=__('bind.title')?></h3>
<p><?=__('bind.desc')?></p><br>
<p><?=htmlspecialchars(__('binding.representation_hint'),ENT_QUOTES,'UTF-8')?></p>
<form method="post" action="vinculos.php#bind"><?=sa_csrf_field()?>
<input type="hidden" name="action" value="bind">
<label><?=__('bind.id')?></label>
<input name="id" placeholder="ark:/12345/..." required>
<br><br><label><?=__('bind.elem')?></label>
<input name="element" placeholder="<?=__('bind.hol')?>" required>
<br><br><label><?=__('bind.val')?></label>
<input name="value" placeholder="URL">
<br><br><label><?=__('bind.mode')?></label>
<select name="mode" class="sa-select">
<option value="set">set</option>
<option value="add">add</option>
<option value="delete">delete</option>
</select>
<p><button><?=__('bind.save')?></button></p>
</form>
<?php if ($bindOut): ?>
<pre class="mono"><?=htmlspecialchars(json_encode($bindOut, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8')?></pre>
<?php endif; ?>
</div>


<div class="card" id="unbound">
<div class="unbound-list">
<h4 class="small"><?=__('mint.unbound')?> (<?=__('mint.unbound2')?><?=count($unboundArks)?>)</h4>
<?php if (!$unboundArks): ?>
<p class="small" style="color:#666;"><?=__('mint.none')?></p>
<?php else: ?>
<table>
<thead>
<tr>
<th style="text-align:left;"><?=__('mint.id')?></th>
<th style="text-align:center;width:180px;"><?=__('mint.acc')?></th>
</tr>
</thead>
<tbody>
<?php foreach ($unboundArks as $uid): ?>
<tr>
<td class="mono"><?=htmlspecialchars($uid, ENT_QUOTES, 'UTF-8')?></td>
<td class="actions" style="text-align:center;">
<a href="#bind" data-ark="<?=htmlspecialchars($uid, ENT_QUOTES, 'UTF-8')?>" onclick="vincularArk(this.dataset.ark); return false;"><?=__('action.bind')?></a>
  &nbsp;|&nbsp;
  <a href="erc.php?id=<?=rawurlencode($uid)?>"><?=htmlspecialchars(__('erc.title'), ENT_QUOTES, 'UTF-8')?></a>
&nbsp;|&nbsp;
<form method="post" action="vinculos.php#unbound" onsubmit="return confirm('<?=__('action.confirmar')?>');"><?=sa_csrf_field()?>
<input type="hidden" name="action" value="issued_delete">
<input type="hidden" name="id" value="<?=htmlspecialchars($uid, ENT_QUOTES, 'UTF-8')?>">
<button style="color:#000000;"><?=__('action.delete')?></button>
</form>
</td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
<?php endif; ?>
</div>
</div>
<div class="card" id="fetch">
<h3><?=__('fetch.title')?></h3>
<p><?=__('fetch.desc')?></p>
<form method="post" action="vinculos.php#fetch"><?=sa_csrf_field()?>
<input type="hidden" name="action" value="fetch">
<input name="id" placeholder="<?=__('fetch.hol')?>" required>
<p><button><?=__('fetch.but')?></button></p>
</form>
<?php if ($fetchOut !== null): ?>
<pre class="mono"><?=htmlspecialchars(json_encode($fetchOut, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8')?></pre>
<?php endif; ?>
</div>
</div>
<?php include __DIR__ . '/app_layout_end.php'; ?>
<?php include 'pie.php'; ?>
</body>
</html>
