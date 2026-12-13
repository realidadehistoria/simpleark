  <footer>
    <p>© 2025–2026 Ismael Cáceres-Correa • Simple ARK · Sociedad Realidad e Historia. <?=__('pie.licencia')?> <a href="https://github.com/realidadehistoria/simpleark/tree/simpleark-php-v2.0.0.0" target="_blank" rel="noopener noreferrer"><?=htmlspecialchars(__('erc.source'), ENT_QUOTES, 'UTF-8')?></a></p>
  </footer>
<script>
(function(){
  const wrap = document.querySelector('.lang-switch');
  if(!wrap) return;
  const native = wrap.querySelector('.lang-switch__select-native');
  const ui = wrap.querySelector('.langui');
  const btn = ui.querySelector('.langui__button');
  const label = ui.querySelector('.langui__label');
  const list = ui.querySelector('.langui__list');
  function applyHtmlLang(code){
    if(!code) return;
    document.documentElement.lang = code;
    var base = code.split('-')[0].toLowerCase();
    var rtl  = ['ar','he','fa','ur'].includes(base);
    document.documentElement.dir = rtl ? 'rtl' : 'ltr';
  }
  function buildList() {
    list.innerHTML = '';
    [...native.options].forEach((opt) => {
      const li = document.createElement('li');
      li.className = 'langui__option';
      li.setAttribute('role','option');
      li.setAttribute('data-value', opt.value);
      li.textContent = opt.textContent;
      if (opt.selected) {
        li.setAttribute('aria-selected','true');
        label.textContent = opt.textContent;
      }
      list.appendChild(li);
    });
  }
  buildList();
  function openList() {
    list.hidden = false;
    ui.setAttribute('aria-expanded','true');
    const current = list.querySelector('[aria-selected="true"]') || list.firstElementChild;
    if (current) current.scrollIntoView({block:'nearest'});
    list.focus();
  }
  function closeList() {
    list.hidden = true;
    ui.setAttribute('aria-expanded','false');
    btn.focus();
  }
  btn.addEventListener('click', () => {
    const expanded = ui.getAttribute('aria-expanded') === 'true';
    expanded ? closeList() : openList();
  });
  list.addEventListener('click', (e) => {
    const li = e.target.closest('.langui__option'); if(!li) return;
    selectValue(li.getAttribute('data-value'));
  });
  function selectValue(val){
    native.value = val;
    list.querySelectorAll('.langui__option').forEach(el=>el.removeAttribute('aria-selected'));
    const chosen = list.querySelector(`.langui__option[data-value="${CSS.escape(val)}"]`);
    if (chosen) chosen.setAttribute('aria-selected','true');
    label.textContent = chosen ? chosen.textContent : val;
    closeList();
    if (typeof native.onchange === 'function') native.onchange();
    else native.dispatchEvent(new Event('change', {bubbles:true}));
    applyHtmlLang(val);
    var url = new URL(window.location.href);
    url.searchParams.set('lang', val);
    window.location.assign(url.toString());
  }
  list.addEventListener('keydown', (e) => {
    const items = [...list.querySelectorAll('.langui__option')];
    let idx = Math.max(0, items.findIndex(el => el.getAttribute('aria-selected') === 'true'));
    if (e.key === 'ArrowDown') { e.preventDefault(); idx = Math.min(items.length-1, idx+1); move(idx); }
    else if (e.key === 'ArrowUp') { e.preventDefault(); idx = Math.max(0, idx-1); move(idx); }
    else if (e.key === 'Home') { e.preventDefault(); move(0); }
    else if (e.key === 'End') { e.preventDefault(); move(items.length-1); }
    else if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); const val = items[idx]?.getAttribute('data-value'); if (val) selectValue(val); }
    else if (e.key === 'Escape') { e.preventDefault(); closeList(); }
    function move(newIdx){
      items.forEach(el=>el.removeAttribute('aria-selected'));
      if(items[newIdx]) { items[newIdx].setAttribute('aria-selected','true'); items[newIdx].scrollIntoView({block:'nearest'}); }
    }
  });
  document.addEventListener('click', (e)=>{
    if (!ui.contains(e.target) && ui.getAttribute('aria-expanded') === 'true') closeList();
  });
  window.addEventListener('pageshow', buildList);
  if (native && native.value) {
    applyHtmlLang(native.value);
  }
})();
(function () {
  document.querySelectorAll('select.sa-select').forEach(function (native) {
    if (native.dataset.saInit === '1') return;
    native.dataset.saInit = '1';
    var wrap = document.createElement('span');
    wrap.className = 'sa-select-wrap';
    native.parentNode.insertBefore(wrap, native);
    wrap.appendChild(native);
    var ui = document.createElement('span');
    ui.className = 'sa-ui';
    ui.setAttribute('role', 'combobox');
    ui.setAttribute('aria-expanded', 'false');
    ui.setAttribute('aria-haspopup', 'listbox');
    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'sa-ui__button';
    var label = document.createElement('span');
    label.className = 'sa-ui__label';
    label.textContent = native.options[native.selectedIndex]?.text || '';
    var arrow = document.createElement('span');
    arrow.className = 'sa-ui__arrow';
    arrow.setAttribute('aria-hidden', 'true');
    arrow.textContent = '▾';
    btn.appendChild(label);
    btn.appendChild(arrow);
    var list = document.createElement('ul');
    list.className = 'sa-ui__list';
    list.setAttribute('role', 'listbox');
    list.tabIndex = -1;
    list.hidden = true;
    ui.appendChild(btn);
    ui.appendChild(list);
    wrap.appendChild(ui);
    native.classList.add('sa-select--native');
    function rebuild() {
      list.innerHTML = '';
      Array.prototype.forEach.call(native.options, function (opt) {
        var li = document.createElement('li');
        li.className = 'sa-ui__option';
        li.setAttribute('role', 'option');
        li.dataset.value = opt.value;
        li.textContent = opt.text;
        if (opt.selected) li.setAttribute('aria-selected', 'true');
        list.appendChild(li);
      });
      label.textContent = native.options[native.selectedIndex]?.text || '';
    }
    rebuild();
    function openList() {
      list.hidden = false;
      ui.setAttribute('aria-expanded', 'true');
      var current = list.querySelector('[aria-selected="true"]') || list.firstElementChild;
      if (current) current.scrollIntoView({block:'nearest'});
      list.focus();
    }
    function closeList() {
      list.hidden = true;
      ui.setAttribute('aria-expanded', 'false');
      btn.focus();
    }
    btn.addEventListener('click', function(){
      var exp = ui.getAttribute('aria-expanded') === 'true';
      exp ? closeList() : openList();
    });
    list.addEventListener('click', function(e){
      var li = e.target.closest('.sa-ui__option');
      if (!li) return;
      selectValue(li.dataset.value);
    });
    function selectValue(val){
      if (native.value !== val) {
        native.value = val;
        native.dispatchEvent(new Event('change', {bubbles:true}));
      }
      list.querySelectorAll('.sa-ui__option').forEach(function(el){ el.removeAttribute('aria-selected'); });
      var chosen = list.querySelector('.sa-ui__option[data-value="'+CSS.escape(val)+'"]');
      if (chosen) chosen.setAttribute('aria-selected', 'true');
      label.textContent = native.options[native.selectedIndex]?.text || val;
      closeList();
    }
    list.addEventListener('keydown', function(e){
      var items = Array.prototype.slice.call(list.querySelectorAll('.sa-ui__option'));
      var idx = Math.max(0, items.findIndex(function(el){ return el.getAttribute('aria-selected') === 'true'; }));
      if (e.key === 'ArrowDown') { e.preventDefault(); idx = Math.min(items.length-1, idx+1); move(idx); }
      else if (e.key === 'ArrowUp') { e.preventDefault(); idx = Math.max(0, idx-1); move(idx); }
      else if (e.key === 'Home') { e.preventDefault(); move(0); }
      else if (e.key === 'End') { e.preventDefault(); move(items.length-1); }
      else if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); var v = items[idx]?.dataset.value; if (v) selectValue(v); }
      else if (e.key === 'Escape') { e.preventDefault(); closeList(); }
      function move(i){
        items.forEach(function(el){ el.removeAttribute('aria-selected'); });
        if (items[i]) { items[i].setAttribute('aria-selected','true'); items[i].scrollIntoView({block:'nearest'}); }
      }
    });
    document.addEventListener('click', function(e){
      if (!ui.contains(e.target) && ui.getAttribute('aria-expanded') === 'true') closeList();
    });
    native.addEventListener('change', rebuild);
  });
})();
(function(){
  var el = document.querySelector('input[name="count"]');
  if (!el) return;
  var msgTooHigh = '<?=sprintf(__('mint.count.too_high'), 30)?>';
  var msgTooLow  = '<?=sprintf(__('mint.count.too_low'), 1)?>';
  var msgStep    = '<?=__('mint.count.step')?>';
  var msgReq     = '<?=__('mint.count.required')?>';
  var msgBad     = '<?=__('mint.count.bad_input')?>';
  el.addEventListener('input', function(){
    this.setCustomValidity('');
  });
  el.addEventListener('invalid', function(){
    if (this.validity.valueMissing) {
      this.setCustomValidity(msgReq);
    } else if (this.validity.badInput) {
      this.setCustomValidity(msgBad);
    } else if (this.validity.rangeOverflow) {
      this.setCustomValidity(msgTooHigh);
    } else if (this.validity.rangeUnderflow) {
      this.setCustomValidity(msgTooLow);
    } else if (this.validity.stepMismatch) {
      this.setCustomValidity(msgStep);
    } else {
      this.setCustomValidity(msgStep);
    }
  });
})();
    function vincularArk(ark) {
      try {
        var bindCard = document.getElementById('bind');
        var idInput = bindCard ? bindCard.querySelector('input[name="id"]') : null;
        if (idInput) {
          idInput.value = ark;
          bindCard.scrollIntoView({ behavior: 'smooth', block: 'start' });
          idInput.focus();
        } else {
          location.hash = '#bind';
        }
      } catch (e) {
        location.hash = '#bind';
      }
    }
</script>
