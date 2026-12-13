<?php
// La navegación es compartida; cada destino conserva su página y su lógica.
$currentPage = basename((string)($_SERVER['SCRIPT_NAME'] ?? 'index.php'));
if ($currentPage === 'erc.php') $currentPage = 'emitidos.php';
if ($currentPage === 'edit.php') $currentPage = 'list.php';
if ($currentPage === 'reset.php') $currentPage = 'configurar.php';
$navigation = [
  ['index.php', 'nav.home'],
  ['emitidos.php', 'nav.issued'],
  ['rules.php', 'nav.rules'],
  ['vinculos.php', 'nav.bindings'],
  ['list.php', 'nav.links'],
  ['configurar.php', 'nav.config'],
  ['token_api.php', 'nav.api_token'],
];
?>
<aside class="sa-sidebar" id="sa-sidebar">
  <nav class="sa-sidebar-nav" aria-label="<?=htmlspecialchars(__('nav.menu'), ENT_QUOTES, 'UTF-8')?>">
    <?php foreach ($navigation as [$url, $key]): ?>
      <a class="sa-nav-link<?=$currentPage === $url ? ' active' : ''?>" href="<?=$url?>"<?=$currentPage === $url ? ' aria-current="page"' : ''?>><?=htmlspecialchars(__($key), ENT_QUOTES, 'UTF-8')?></a>
    <?php endforeach; ?>
    <a class="sa-nav-link" href="https://simpleark.gestioneditorial.cl/manual/" target="_blank" rel="noopener noreferrer"><?=htmlspecialchars(__('nav.manual'), ENT_QUOTES, 'UTF-8')?></a>
    <a class="sa-nav-link" href="servicestatus.php" target="_blank" rel="noopener noreferrer"><?=htmlspecialchars(__('nav.status'), ENT_QUOTES, 'UTF-8')?></a>
  </nav>
</aside>
