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
$pdo = new PDO('sqlite:' . $cfg['db_path']);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('PRAGMA busy_timeout=5000');
function ensure_rules_schema(PDO $pdo): void {
$pdo->exec(
'CREATE TABLE IF NOT EXISTS redirect_rules (
id INTEGER PRIMARY KEY AUTOINCREMENT,
priority INTEGER NOT NULL,
naan TEXT NOT NULL,
shoulder TEXT NOT NULL DEFAULT "",
base_url TEXT NOT NULL,
enabled INTEGER NOT NULL DEFAULT 1
)'
);
$cols = $pdo->query('PRAGMA table_info(redirect_rules)')->fetchAll(PDO::FETCH_ASSOC);
$hasShoulder = false;
foreach ($cols as $c) {
if (($c['name'] ?? '') === 'shoulder') { $hasShoulder = true; break; }
}
if (!$hasShoulder) {
$pdo->exec('ALTER TABLE redirect_rules ADD COLUMN shoulder TEXT NOT NULL DEFAULT ""');
}
$pdo->exec('CREATE INDEX IF NOT EXISTS idx_redirect_rules_naan_priority ON redirect_rules(naan, priority)');
$pdo->exec('CREATE INDEX IF NOT EXISTS idx_redirect_rules_naan_shoulder_priority ON redirect_rules(naan, shoulder, priority)');
}
function parse_rule_key(string $raw): array {
$s = trim($raw);
if ($s === '') return ['', ''];
if (filter_var($s, FILTER_VALIDATE_URL)) {
$path = (string) parse_url($s, PHP_URL_PATH);
$s = ltrim($path, '/');
}
if (stripos($s, 'ark:/') === 0) {
$s = substr($s, 5);
} elseif (stripos($s, 'ark:') === 0) {
$s = substr($s, 4);
}
$s = trim($s);
$s = trim($s, "/ \t\r\n");
$parts = explode('/', $s, 2);
$naan = trim($parts[0] ?? '');
$rest = trim($parts[1] ?? '');
if (!preg_match('~^[0-9]+$~', $naan)) return ['', ''];
if ($rest === '') return [$naan, ''];
$seg = explode('/', $rest, 2)[0];
$seg = strtolower(trim($seg));
if (preg_match('~^([a-km-z]+[1-9])~', $seg, $m)) {
return [$naan, $m[1]];
}
return [$naan, ''];
}

/**
 * Importante:
 * - NO agrega ni quita "/" al final.
 * - Mantiene la URL tal cual el usuario la escribió (salvo trim de espacios/saltos de línea).
 * - Solo valida que sea URL http/https válida.
 */
function normalize_base_url(string $raw): string {
$u = trim($raw);
if ($u === '') return '';
if (!filter_var($u, FILTER_VALIDATE_URL)) return '';
$scheme = strtolower((string)parse_url($u, PHP_URL_SCHEME));
if (!in_array($scheme, ['http', 'https'], true)) return '';
return $u; // <-- NO rtrim: preserva "/" final si el usuario lo escribió
}

function format_rule_key(string $naan, string $shoulder): string {
return ($shoulder !== '') ? ($naan . '/' . $shoulder) : $naan;
}
ensure_rules_schema($pdo);
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
$action = (string)($_POST['action'] ?? '');
if ($action === 'create' || $action === 'update') {
[$naan, $shoulder] = parse_rule_key((string)($_POST['naan'] ?? ''));
$base = normalize_base_url((string)($_POST['base_url'] ?? ''));
if ($naan === '') {
$error = __('rules.err.naan');
} elseif ($base === '') {
$error = __('rules.err.base_url');
} else {
if ($action === 'create') {
$max = (int)($pdo->query('SELECT COALESCE(MAX(priority),0) FROM redirect_rules')->fetchColumn() ?: 0);
$prio = $max + 10;
$st = $pdo->prepare(
'INSERT INTO redirect_rules(priority, naan, shoulder, base_url, enabled)
VALUES(:p,:n,:s,:b,1)'
);
$st->execute([':p' => $prio, ':n' => $naan, ':s' => $shoulder, ':b' => $base]);
} else {
$id = (int)($_POST['id'] ?? 0);
if ($id > 0) {
$st = $pdo->prepare('UPDATE redirect_rules SET naan=:n, shoulder=:s, base_url=:b WHERE id=:id');
$st->execute([':n' => $naan, ':s' => $shoulder, ':b' => $base, ':id' => $id]);
}
}
header('Location: rules.php');
exit;
}
}
if ($action === 'delete') {
$id = (int)($_POST['id'] ?? 0);
if ($id > 0) {
$st = $pdo->prepare('DELETE FROM redirect_rules WHERE id = :id');
$st->execute([':id' => $id]);
}
header('Location: rules.php');
exit;
}
if ($action === 'move_up' || $action === 'move_down') {
$id = (int)($_POST['id'] ?? 0);
if ($id > 0) {
$pdo->beginTransaction();
try {
$rowSt = $pdo->prepare('SELECT id, priority FROM redirect_rules WHERE id = :id');
$rowSt->execute([':id' => $id]);
$cur = $rowSt->fetch(PDO::FETCH_ASSOC);
if ($cur) {
$curPrio = (int)$cur['priority'];
if ($action === 'move_up') {
$nSt = $pdo->prepare('SELECT id, priority FROM redirect_rules WHERE priority < :p ORDER BY priority DESC, id DESC LIMIT 1');
} else {
$nSt = $pdo->prepare('SELECT id, priority FROM redirect_rules WHERE priority > :p ORDER BY priority ASC, id ASC LIMIT 1');
}
$nSt->execute([':p' => $curPrio]);
$nbr = $nSt->fetch(PDO::FETCH_ASSOC);
if ($nbr) {
$nbrId = (int)$nbr['id'];
$nbrPrio = (int)$nbr['priority'];
$u = $pdo->prepare('UPDATE redirect_rules SET priority = :p WHERE id = :id');
$u->execute([':p' => $nbrPrio, ':id' => $id]);
$u->execute([':p' => $curPrio, ':id' => $nbrId]);
}
}
$pdo->commit();
} catch (Throwable $e) {
$pdo->rollBack();
throw $e;
}
}
header('Location: rules.php');
exit;
}
}
$editId = (int)($_GET['edit'] ?? 0);
$editRow = null;
if ($editId > 0) {
$st = $pdo->prepare('SELECT id, naan, shoulder, base_url FROM redirect_rules WHERE id = :id');
$st->execute([':id' => $editId]);
$editRow = $st->fetch(PDO::FETCH_ASSOC) ?: null;
}
$rows = $pdo->query(
'SELECT id, priority, naan, shoulder, base_url
FROM redirect_rules
ORDER BY priority ASC, id ASC'
)->fetchAll(PDO::FETCH_ASSOC);
$___lang = i18n_lang();
$___base = strtolower(substr($___lang, 0, 2));
$___rtl = in_array($___base, ['ar','he','fa','ur']) ? 'rtl' : 'ltr';
$naanTextareaVal = '';
if ($editRow) {
$naanTextareaVal = format_rule_key((string)$editRow['naan'], (string)($editRow['shoulder'] ?? ''));
}
?>
<!doctype html>
<html lang="<?=htmlspecialchars($___lang, ENT_QUOTES, 'UTF-8')?>" dir="<?=$___rtl?>">
<head>
<meta charset="utf-8">
<title>Simple ARK · <?=htmlspecialchars(__('rules.title'), ENT_QUOTES, 'UTF-8')?></title>
<link rel="icon" href="assets/favicon.ico" type="image/x-icon">
<?php include __DIR__ . '/theme_head.php'; ?>
<style>
textarea{width:100%;min-height:44px;resize:vertical;}
textarea.big{min-height:88px;}
table{width:100%;border-collapse:collapse;}
th,td{padding:8px 10px;border-bottom:1px solid var(--border);vertical-align:top;}
th{font-size:12px;text-transform:uppercase;letter-spacing:.04em;color:var(--muted);text-align:left;}
.actions form{display:inline;}
.actions a,.actions button{background:none;border:none;color:#03c1a7;cursor:pointer;padding:0;}
.muted{color:var(--muted);font-size:12px;line-height:1.6;}
.mono{font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,"Liberation Mono",monospace;}
</style>
</head>
<body>
<?php include __DIR__ . '/app_layout_start.php'; ?>
<div class="container">
<h2><?=htmlspecialchars(__('rules.title'), ENT_QUOTES, 'UTF-8')?></h2>
<?php if ($error): ?>
<div class="card" style="border-color:#f87171;background:#fee2e2;color:#b91c1c;">
<?=htmlspecialchars($error, ENT_QUOTES, 'UTF-8')?>
</div>
<?php endif; ?>
<div class="card">
<h3 style="margin-top:0;">
<?=htmlspecialchars($editRow ? __('rules.form.edit') : __('rules.form.create'), ENT_QUOTES, 'UTF-8')?>
</h3>
<form method="post"><?=sa_csrf_field()?>
<input type="hidden" name="action" value="<?= $editRow ? 'update' : 'create' ?>">
<?php if ($editRow): ?>
<input type="hidden" name="id" value="<?= (int)$editRow['id'] ?>">
<?php endif; ?>
<label><?=htmlspecialchars(__('rules.label.naan'), ENT_QUOTES, 'UTF-8')?></label>
<p class="muted" style="margin-top:14px;"><?=__('rules.label.naan2')?></p>
<textarea name="naan" required><?=htmlspecialchars($editRow ? $naanTextareaVal : '', ENT_QUOTES, 'UTF-8')?></textarea>
<label style="margin-top:10px;display:block;"><?=htmlspecialchars(__('rules.label.base_url'), ENT_QUOTES, 'UTF-8')?></label>
<p class="muted" style="margin-top:14px;"><?=__('rules.label.base_url2')?></p>
<textarea name="base_url" class="big" required><?=htmlspecialchars((string)($editRow['base_url'] ?? ''), ENT_QUOTES, 'UTF-8')?></textarea>
<p style="margin-top:12px;">
<button><?=htmlspecialchars($editRow ? __('rules.save') : __('rules.add'), ENT_QUOTES, 'UTF-8')?></button>
<?php if ($editRow): ?>
<a href="rules.php" style="margin-left:10px;">(<?=htmlspecialchars(__('rules.cancel'), ENT_QUOTES, 'UTF-8')?>)</a>
<?php endif; ?>
</p>
<p class="muted"><?=htmlspecialchars(__('rules.help.naan'), ENT_QUOTES, 'UTF-8')?></p>
</form>
</div>
<div class="card">
<h3 style="margin-top:0;"><?=htmlspecialchars(__('rules.list.title'), ENT_QUOTES, 'UTF-8')?></h3>
<?php if (!$rows): ?>
<p class="muted"><?=htmlspecialchars(__('rules.none'), ENT_QUOTES, 'UTF-8')?></p>
<?php else: ?>
<table>
<thead>
<tr>
<th style="width:70px;">#</th>
<th style="width:130px;"><?=htmlspecialchars(__('rules.th.naan'), ENT_QUOTES, 'UTF-8')?></th>
<th><?=htmlspecialchars(__('rules.th.base_url'), ENT_QUOTES, 'UTF-8')?></th>
<th style="width:190px;"><?=htmlspecialchars(__('rules.th.actions'), ENT_QUOTES, 'UTF-8')?></th>
</tr>
</thead>
<tbody>
<?php foreach ($rows as $i => $r): ?>
<tr>
<td class="mono"><?= (int)($i + 1) ?></td>
<td class="mono"><?=htmlspecialchars(format_rule_key((string)$r['naan'], (string)($r['shoulder'] ?? '')), ENT_QUOTES, 'UTF-8')?></td>
<td class="mono"><?=htmlspecialchars((string)$r['base_url'], ENT_QUOTES, 'UTF-8')?></td>
<td class="actions">
<form method="post"><?=sa_csrf_field()?>
<input type="hidden" name="action" value="move_up">
<input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
<button title="<?=htmlspecialchars(__('rules.action.up'), ENT_QUOTES, 'UTF-8')?>">↑</button>
</form>
<form method="post"><?=sa_csrf_field()?>
<input type="hidden" name="action" value="move_down">
<input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
<button title="<?=htmlspecialchars(__('rules.action.down'), ENT_QUOTES, 'UTF-8')?>">↓</button>
</form>
&nbsp;
<a href="rules.php?edit=<?= (int)$r['id'] ?>"><?=htmlspecialchars(__('rules.action.edit'), ENT_QUOTES, 'UTF-8')?></a>
&nbsp;
<form method="post" onsubmit="return confirm('<?=htmlspecialchars(__('rules.confirm_delete'), ENT_QUOTES, 'UTF-8')?>');"><?=sa_csrf_field()?>
<input type="hidden" name="action" value="delete">
<input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
<button><?=htmlspecialchars(__('rules.action.delete'), ENT_QUOTES, 'UTF-8')?></button>
</form>
</td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
<?php endif; ?>
<p class="muted" style="margin-top:14px;">
<?=htmlspecialchars(__('rules.note'), ENT_QUOTES, 'UTF-8')?>
</p>
</div>
</div>
<?php include __DIR__ . '/app_layout_end.php'; ?>
<?php include 'pie.php'; ?>
</body>
</html>