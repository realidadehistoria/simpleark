<?php
declare(strict_types=1);
/** Copyright (c) 2026 Ismael Cáceres-Correa. SPDX-License-Identifier: AGPL-3.0-only */
require_once __DIR__.'/class/admin_security.php';
sa_admin_session();
if (!file_exists(__DIR__.'/installed.flag')) {header('Location: install.php');exit;}
$cfg=include __DIR__.'/config.php';
require __DIR__.'/i18n.php'; i18n_bootstrap($cfg);
if (!isset($_SESSION['user'])) {header('Location: index.php');exit;}
require_once __DIR__.'/class/ArkErcStore.php';
$id=$_GET['id']??'';
if(!is_string($id)||!preg_match('~^ark:/?[0-9]+/[^\s\x00-\x1f\x7f?#]{1,2048}$~D',$id)) {http_response_code(404);exit;}
$db=new PDO('sqlite:'.$cfg['db_path']); $db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION); $db->exec('PRAGMA busy_timeout=5000');
$error=false;$saved=false;$fields=[];
try {
    if(!ArkErcStore::exists($db,$id)){http_response_code(404);exit;}
    ArkErcStore::ensure($db);
    if($_SERVER['REQUEST_METHOD']==='POST') {
        ArkErcStore::save($db,$id,$_POST);
        header('Location: erc.php?id='.rawurlencode($id).'&saved=1');exit;
    }
    $fields=ArkErcStore::read($db,$id);$saved=isset($_GET['saved']);
} catch(Throwable $e) {$error=true;http_response_code(500);}
function erc_h($value): string {return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
$___lang=i18n_lang();$___rtl=$___lang==='ar'?'rtl':'ltr';
?>
<!doctype html>
<html lang="<?=erc_h($___lang)?>" dir="<?=$___rtl?>">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Simple ARK · <?=erc_h(__('erc.title'))?></title><link rel="icon" href="assets/favicon.ico" type="image/x-icon">
<?php include __DIR__.'/theme_head.php'; ?></head>
<body><?php include __DIR__.'/app_layout_start.php'; ?>
<div class="container"><h2><?=erc_h(__('erc.title'))?></h2>
<p><a href="emitidos.php#list"><?=erc_h(__('erc.back'))?></a></p>
<?php if($error): ?><p role="alert"><?=erc_h(__('erc.error'))?></p><?php else: ?>
<?php if($saved): ?><p role="status"><?=erc_h(__('erc.saved'))?></p><?php endif; ?>
<form method="post" action="erc.php?id=<?=rawurlencode($id)?>" class="card"><?=sa_csrf_field()?>
<p class="small"><?=erc_h(__('erc.note'))?></p>
<?php foreach(['who','what','when'] as $key): ?>
<label for="erc-<?=$key?>"><?=erc_h(__('erc.'.$key))?></label>
<textarea id="erc-<?=$key?>" name="<?=$key?>" maxlength="4096" rows="2"><?=erc_h($fields[$key]??'')?></textarea>
<?php endforeach; ?>
<label for="erc-where"><?=erc_h(__('erc.where'))?></label><input id="erc-where" value="<?=erc_h($id)?>" readonly dir="ltr">
<p><button><?=erc_h(__('erc.save'))?></button></p>
</form><?php endif; ?></div>
<?php include __DIR__.'/app_layout_end.php'; include __DIR__.'/pie.php'; ?></body></html>
