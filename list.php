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
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete'])) {
  $id   = (string) $_POST['id'];
  $elem = (string) $_POST['elem'];
  $minter->bind($id, $elem, null, 'delete');
  header('Location: list.php');
  exit;
}
$q = trim($_GET['q'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 50;
$offset = ($page - 1) * $perPage;
$limitInt  = max(1, (int)$perPage);
$offsetInt = max(0, (int)$offset);
if ($q !== '') {
  $countStmt = $pdo->prepare(
    'SELECT COUNT(*) AS c
       FROM bindings
      WHERE id   LIKE :q
         OR elem LIKE :q
         OR val  LIKE :q'
  );
  $countStmt->bindValue(':q', '%'.$q.'%', PDO::PARAM_STR);
  $countStmt->execute();
} else {
  $countStmt = $pdo->query('SELECT COUNT(*) AS c FROM bindings');
}
$total = (int)($countStmt->fetch(PDO::FETCH_ASSOC)['c'] ?? 0);
if ($q !== '') {
  $sql = sprintf(
    'SELECT id, elem, val
       FROM bindings
      WHERE id   LIKE :q
         OR elem LIKE :q
         OR val  LIKE :q
      ORDER BY id COLLATE NOCASE, elem COLLATE NOCASE
      LIMIT %d OFFSET %d',
    $limitInt,
    $offsetInt
  );
  $stmt = $pdo->prepare($sql);
  $stmt->bindValue(':q', '%'.$q.'%', PDO::PARAM_STR);
  $stmt->execute();
} else {
  $sql = sprintf(
    'SELECT id, elem, val
       FROM bindings
      ORDER BY id COLLATE NOCASE, elem COLLATE NOCASE
      LIMIT %d OFFSET %d',
    $limitInt,
    $offsetInt
  );
  $stmt = $pdo->query($sql);
}
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
$totalPages = max(1, (int)ceil($total / $perPage));
$page = min(max(1, $page), $totalPages);
$hasPrev = $page > 1;
$hasNext = $page < $totalPages;
function pageUrl(int $p): string {
  $qs = $_GET;
  $qs['page'] = $p;
  return 'list.php?' . http_build_query($qs);
}
$resetUrl = 'list.php';
  $___lang = i18n_lang();
  $___base = strtolower(substr($___lang, 0, 2));
  $___rtl  = in_array($___base, ['ar','he','fa','ur']) ? 'rtl' : 'ltr';
?>
<!doctype html>
  <html lang="<?=htmlspecialchars($___lang, ENT_QUOTES, 'UTF-8')?>" dir="<?=$___rtl?>">
<head>
  <meta charset="utf-8">
  <title>Simple ARK · <?=__('list.title')?></title>
  <link rel="icon" href="assets/favicon.ico" type="image/x-icon">
  <?php include __DIR__ . '/theme_head.php'; ?>
  <style>
    .pager { display:flex; gap:8px; align-items:center; justify-content:flex-end; margin:8px 0 16px; }
    .pager a, .pager span {
      padding:6px 10px; border:1px solid var(--border); border-radius:8px; text-decoration:none;
    }
    .pager .active { font-weight:bold; background:var(--card); }
    .muted { color:#666; font-size:0.9em; }
    .mono  { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, "Liberation Mono", monospace; }
    td.wrap { word-break: break-word; }
  </style>
</head>
<body>
  <?php include __DIR__ . '/app_layout_start.php'; ?>
<div class="container">
    <h2><?=__('list.title')?></h2>
    <form method="get" class="card" style="margin-bottom:12px;">
      <label><?=__('list.search')?></label>
      <div style="display:flex; gap:8px;">
        <input type="text" name="q" value="<?=htmlspecialchars($q, ENT_QUOTES, 'UTF-8')?>"
               placeholder="<?=__('list.placeholder')?>">
        <button><?=__('list.buscar')?></button>
        <?php if ($q !== ''): ?>
          <a href="<?=$resetUrl?>" class="button" style="margin-left:8px; background:none;border:none;color:#000000;cursor:pointer;padding:0; text-decoration:none;"><?=__('list.reset')?></a>
        <?php endif; ?>
      </div>
      <p class="muted">
        <?php if ($q !== ''): ?>
          <?=__('list.showing1')?> <strong><?=htmlspecialchars($q, ENT_QUOTES, 'UTF-8')?></strong>
          — <?=$total?> <?=__('list.showing2')?>
        <?php else: ?>
          <?=__('list.full1')?> — <?=$total?> <?=__('list.full2')?>
        <?php endif; ?>
      </p>
    </form>
    <?php if (!$rows): ?>
      <p><?=__('list.none')?></p>
    <?php else: ?>
      <div class="pager">
        <?php if ($hasPrev): ?><a href="<?=pageUrl($page-1)?>"><?=__('pager.prev')?></a><?php else: ?><span><?=__('pager.prev')?></span><?php endif; ?>
        <span><?=__('pager.page1')?> <?=$page?> <?=__('pager.page2')?> <?=$totalPages?></span>
        <?php if ($hasNext): ?><a href="<?=pageUrl($page+1)?>"><?=__('pager.next')?></a><?php else: ?><span><?=__('pager.next')?></span><?php endif; ?>
      </div>
      <div class="card">
        <table style="width:100%; border-collapse: collapse;">
          <thead>
            <tr>
              <th style="text-align:left; padding:8px; border-bottom:1px solid var(--border);"><?=__('list.id')?></th>
              <th style="text-align:left; padding:8px; border-bottom:1px solid var(--border);"><?=__('list.elem')?></th>
              <th style="text-align:left; padding:8px; border-bottom:1px solid var(--border);"><?=__('list.val')?></th>
              <th style="padding:8px; border-bottom:1px solid var(--border);"><?=__('list.actions')?></th>
            </tr>
          </thead>
          <tbody>
          <?php foreach ($rows as $row): ?>
            <tr>
              <td style="padding:8px; border-bottom:1px solid var(--border); white-space: nowrap;" class="mono">
                <?=htmlspecialchars((string)$row['id'], ENT_QUOTES, 'UTF-8')?>
              </td>
              <td style="padding:8px; border-bottom:1px solid var(--border);" class="mono">
                <?=htmlspecialchars((string)$row['elem'], ENT_QUOTES, 'UTF-8')?>
              </td>
              <td style="padding:8px; border-bottom:1px solid var(--border);" class="wrap">
                <?=htmlspecialchars((string)$row['val'], ENT_QUOTES, 'UTF-8')?>
              </td>
              <td style="padding:8px; border-bottom:1px solid var(--border); text-align:center;">
                <a style="background:none;border:none;color:#03c1a7;cursor:pointer;padding:0;"
                   href="edit.php?id=<?=urlencode((string)$row['id'])?>&amp;elem=<?=urlencode((string)$row['elem'])?>"><?=__('list.edit')?></a>
                | <a href="erc.php?id=<?=rawurlencode((string)$row['id'])?>"><?=htmlspecialchars(__('erc.title'), ENT_QUOTES, 'UTF-8')?></a>
                |
                <form method="post" style="display:inline" onsubmit="return confirm('¿Eliminar esta vinculación?');"><?=sa_csrf_field()?>
                  <input type="hidden" name="delete" value="1">
                  <input type="hidden" name="id" value="<?=htmlspecialchars((string)$row['id'], ENT_QUOTES, 'UTF-8')?>">
                  <input type="hidden" name="elem" value="<?=htmlspecialchars((string)$row['elem'], ENT_QUOTES, 'UTF-8')?>">
                  <button style="background:none;border:none;color:#000000;cursor:pointer;padding:0;"><?=__('list.remove')?></button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <div class="pager">
        <?php if ($hasPrev): ?><a href="<?=pageUrl($page-1)?>"><?=__('pager.prev')?></a><?php else: ?><span><?=__('pager.prev')?></span><?php endif; ?>
        <span><?=__('pager.page1')?> <?=$page?> <?=__('pager.page2')?> <?=$totalPages?></span>
        <?php if ($hasNext): ?><a href="<?=pageUrl($page+1)?>"><?=__('pager.next')?></a><?php else: ?><span><?=__('pager.next')?></span><?php endif; ?>
      </div>
    <?php endif; ?>
  </div>
   <?php include __DIR__ . '/app_layout_end.php'; ?>
<?php include 'pie.php'; ?>
</body>
</html>