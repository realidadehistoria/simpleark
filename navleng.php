<?php
$lang = i18n_lang();
?>
<div class="sa-appearance-language">
  <button type="button" class="sa-contrast-toggle"
          aria-pressed="false"
          data-enable-label="<?=htmlspecialchars(__('ui.contrast.enable'), ENT_QUOTES, 'UTF-8')?>"
          data-disable-label="<?=htmlspecialchars(__('ui.contrast.disable'), ENT_QUOTES, 'UTF-8')?>"
          aria-label="<?=htmlspecialchars(__('ui.contrast.enable'), ENT_QUOTES, 'UTF-8')?>"
          title="<?=htmlspecialchars(__('ui.contrast.enable'), ENT_QUOTES, 'UTF-8')?>">
    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
      <circle cx="12" cy="12" r="9"></circle>
      <path d="M12 3a9 9 0 0 1 0 18Z" fill="currentColor" stroke="none"></path>
    </svg>
  </button>
<form method="get" class="lang-switch" style="display:inline-block;margin-left:12px;">
  <select name="lang" class="lang-switch__select-native" onchange="this.form.submit()">
    <option value="es" <?=$lang==='es'?'selected':''?>>ES</option>
    <option value="pt" <?=$lang==='pt'?'selected':''?>>PT</option>
    <option value="en" <?=$lang==='en'?'selected':''?>>EN</option>
    <option value="fr" <?=$lang==='fr'?'selected':''?>>FR</option>
    <option value="ar" <?=$lang==='ar'?'selected':''?>>AR</option>
  </select>
  <div class="langui" data-lang-switch aria-label="Language" role="combobox" aria-expanded="false" aria-haspopup="listbox">
    <button type="button" class="langui__button" aria-labelledby="langui-label">
      <span id="langui-label" class="langui__label">ES</span>
      <span class="langui__arrow" aria-hidden="true">▾</span>
    </button>
    <ul class="langui__list" role="listbox" tabindex="-1" hidden>
    </ul>
  </div>
</form>
</div>
<script>
(function () {
  var toggle = document.querySelector('.sa-contrast-toggle');
  if (!toggle) return;
  function updateButton() {
    var active = document.documentElement.classList.contains('sa-high-contrast');
    var label = active ? toggle.dataset.disableLabel : toggle.dataset.enableLabel;
    toggle.setAttribute('aria-pressed', active ? 'true' : 'false');
    toggle.setAttribute('aria-label', label);
    toggle.setAttribute('title', label);
  }
  updateButton();
  toggle.addEventListener('click', function () {
    var active = document.documentElement.classList.toggle('sa-high-contrast');
    try {
      window.localStorage.setItem('simpleark:highContrast', active ? '1' : '0');
    } catch (e) { /* La alternancia funciona incluso si el navegador bloquea el almacenamiento. */ }
    updateButton();
  });
})();
</script>
