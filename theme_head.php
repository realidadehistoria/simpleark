<?php
// Esta cabecera aplica la preferencia visual antes de mostrar el contenido.
// La URL de los estilos se decide al generar la página, no mediante JavaScript tardío.
$saStylesheetUrl = isset($saStylesheetHref) ? (string)$saStylesheetHref : 'assets/style.css';
$saStylesheetFile = __DIR__ . '/assets/style.css';
$saStylesheetVersion = is_file($saStylesheetFile) ? (string) filemtime($saStylesheetFile) : '1';
?>
<script>
(function () {
  try {
    if (window.localStorage.getItem('simpleark:highContrast') === '1') {
      document.documentElement.classList.add('sa-high-contrast');
    }
  } catch (e) { /* Cuando no se permite almacenamiento, se conserva el tema claro. */ }
})();
</script>
<style>
/* Fondo provisional previo a la descarga de CSS: evita el destello claro. */
html.sa-high-contrast, html.sa-high-contrast body { background: #171717; color: #ededed; }
</style>
<link rel="stylesheet" href="<?=htmlspecialchars($saStylesheetUrl, ENT_QUOTES, 'UTF-8')?>?v=<?=htmlspecialchars($saStylesheetVersion, ENT_QUOTES, 'UTF-8')?>">
