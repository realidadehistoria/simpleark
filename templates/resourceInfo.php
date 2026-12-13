<?php
/** Copyright (c) 2026 Ismael Cáceres-Correa. Affiliation: Realidad e Historia. AGPL-3.0-only. */
// Standalone, theme-independent OPS information page. Values supplied by the validated resolver.
// Legacy template must not be executable as a standalone public PHP endpoint.
if (!function_exists('__') || !isset($meta, $info, $target, $assetBase, $locale)) {
    http_response_code(404);
    exit;
}
$e = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$t = static fn($k) => __('plugins.pubIds.simplearkpubid.'.$k);
$title = $t('resolver.resourceInfo.title');
$names = array_map(static fn($a) => $a['literal'] ?? trim(($a['given']??'').' '.($a['family']??'')), $meta['author']??[]);
$locale = str_replace('_','-',(string)$locale);
?>
<!doctype html>
<html lang="<?= $e($locale) ?>"<?= preg_match('/^(ar|fa|he|ur)(-|$)/i',$locale)?' dir="rtl"':'' ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Simple ARK · <?= $e($title) ?></title>
<link rel="icon" href="<?= $e($assetBase.'/favicon.ico') ?>">
<link rel="stylesheet" href="<?= $e($assetBase.'/resourceInfo.css') ?>">
</head>
<body class="sa-resolver">
<main class="sa-shell">
<div class="sa-brand"><img class="sa-logo" alt="Simple ARK" src="<?= $e($assetBase.'/logo.svg') ?>"></div>
<section class="sa-card sa-info">
<h1><?= $e($title) ?></h1>
<p class="sa-info-title"><?= $e($meta['title']??'') ?></p>
<?php if ($names): ?><p><?= $e(implode('; ',$names)) ?></p><?php endif; ?>
<?php if (!empty($meta['container-title'])): ?><p><?= $e($meta['container-title']) ?></p><?php endif; ?>
<?php if (!empty($meta['version'])): ?><p><?= $e($t('info.version')) ?>: <?= $e($meta['version']) ?></p><?php endif; ?>
<p><strong>ARK:</strong> <a href="<?= $e($meta['URL']) ?>"><?= $e($meta['URL']) ?></a></p>
<?php if (!empty($meta['DOI'])): ?><p><strong>DOI:</strong> <a href="<?= $e('https://doi.org/'.$meta['DOI']) ?>"><?= $e($meta['DOI']) ?></a></p><?php endif; ?>
<?php if ($info['requestedArk']!==$meta['id']): ?><p><?= $e($t('info.ancestor')) ?> <code><?= $e($info['requestedArk']) ?></code></p><?php endif; ?>
<p><a class="sa-link" href="<?= $e($target) ?>"><?= $e($t('resolver.resourceInfo.open')) ?></a></p>
</section>
<section class="sa-card sa-info">
<h2><?= $e($t('info.citation')) ?></h2>
<?php if ($info['citation']!==''): ?>
<?php if ($info['styles']): ?><nav class="sa-info-links" aria-label="<?= $e($t('info.styles')) ?>">
<?php foreach ($info['styles'] as $s): ?><a href="<?= $e($s['url']) ?>"<?= $s['id']===$info['selected']?' aria-current="page"':'' ?>><?= $e($s['title']) ?></a><?php endforeach; ?>
</nav><?php endif; ?>
<div class="sa-info-citation"><?= $info['citation'] /* Native CSL HTML, as in its own citation block. */ ?></div>
<?php else: ?><p><?= $e($t('info.citationUnavailable')) ?></p><?php endif; ?>
<h3><?= $e($t('info.export')) ?></h3>
<nav class="sa-info-links" aria-label="<?= $e($t('info.export')) ?>">
<?php foreach ($downloads as $d): ?><a href="<?= $e($d['url']) ?>"><?= $e($d['title']) ?></a><?php endforeach; ?>
</nav>
</section>
<section class="sa-card sa-info">
<h2><?= $e($t('info.policy')) ?></h2>
<p><?= $e($t('info.policy.scope')) ?></p>
<?php if (($info['policy']['status']??'')==='stale'): ?><p><?= $e($t('info.policy.stale')) ?></p><?php endif; ?>
<?php if ($policy): ?><dl class="sa-policy"><?php foreach ($policy as $p): ?><dt><?= $e($p['original']) ?></dt><?php if ($p['description']!==$p['original']): ?><dd><?= $e($p['description']) ?></dd><?php endif; ?><?php endforeach; ?></dl>
<?php elseif (($info['policy']['status']??'')==='notReported'): ?><p><?= $e($t('info.policy.notReported')) ?></p>
<?php else: ?><p><?= $e($t('info.policy.unavailable')) ?></p><?php endif; ?>
<?php if (!empty($info['policy']['source'])): ?><p><a href="<?= $e($info['policy']['source']) ?>"><?= $e($t('info.policy.source')) ?></a></p><?php endif; ?>
</section>
</main>
</body>
</html>
