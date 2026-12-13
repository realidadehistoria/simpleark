<?php
// Cabecera y estructura visual compartidas por las páginas administrativas.
?>
<header class="sa-app-header">
  <h1><img src="assets/logo.svg" class="sa-logo-light" alt="Simple ARK">
<img src="assets/logo-dark.svg" class="sa-logo-dark" alt="Simple ARK"></h1>
  <div class="sa-header-actions">
    <?php include __DIR__ . '/navleng.php'; ?>
    <form method="post" action="index.php" style="margin:0"><?=sa_csrf_field()?><button class="sa-logout" name="logout" value="1"><?=htmlspecialchars(__('nav.logout'), ENT_QUOTES, 'UTF-8')?></button></form>
    <button class="sa-sidebar-toggle" type="button" aria-controls="sa-sidebar" aria-expanded="false" aria-label="<?=htmlspecialchars(__('nav.menu'), ENT_QUOTES, 'UTF-8')?>">
      <span aria-hidden="true">&#9776;</span>
    </button>
  </div>
</header>
<div class="sa-app-shell">
  <?php include __DIR__ . '/navbar.php'; ?>
  <main class="sa-app-main" id="sa-main">
<script>
(function () {
  var button = document.querySelector('.sa-sidebar-toggle');
  var sidebar = document.getElementById('sa-sidebar');
  if (!button || !sidebar) return;
  button.addEventListener('click', function () {
    var expanded = button.getAttribute('aria-expanded') !== 'true';
    sidebar.classList.toggle('sa-sidebar--open', expanded);
    button.setAttribute('aria-expanded', expanded ? 'true' : 'false');
  });
})();
</script>
