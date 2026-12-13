/*
 * OPS 3.5.x: restore the saved vorArk value in the SPA editorial Relations form.
 * OPS' compiled component sets relationStatus and vorDoi when the selected
 * publication changes, but does not know about optional plugin fields.
 * Read through OPS' own authorized publication API (no plugin read endpoint).
 */
(function () {
  'use strict';

  var ROOT = '.pkpWorkflow__publicationRelation';
  var INPUT = 'input[name="vorArk"]';
  var pending = false;

  function inspect() {
    pending = false;
    document.querySelectorAll(ROOT + ' ' + INPUT).forEach(function (input) {
      var form = input.closest('form');
      if (!form) return;
      var action = form.getAttribute('action') || '';
      if (!action || action === 'emit') return;
      var target;
      try {
        target = new URL(action, window.location.href);
      } catch (error) {
        return;
      }
      // Never fetch third-party URLs or anything other than a publication.
      if (target.origin !== window.location.origin ||
          !/\/api\/v1\/submissions\/[0-9]+\/publications\/[0-9]+\/?$/.test(target.pathname)) return;
      var key = target.href;
      if (input.dataset.simplearkVorArkLoaded === key) return;
      input.dataset.simplearkVorArkLoaded = key;
      var initial = input.value;
      fetch(target.href, {
        method: 'GET',
        credentials: 'same-origin',
        headers: { 'Accept': 'application/json' }
      }).then(function (response) {
        if (!response.ok) throw new Error('Unable to read publication');
        return response.json();
      }).then(function (publication) {
        // Do not overwrite input typed while the request was in progress, or
        // populate a field that has since switched to another publication.
        if (!input.isConnected || input.value !== initial ||
            input.dataset.simplearkVorArkLoaded !== key) return;
        var currentForm = input.closest('form');
        if (!currentForm || new URL(currentForm.getAttribute('action') || '', window.location.href).href !== key) return;
        var value = typeof publication.vorArk === 'string' ? publication.vorArk : '';
        input.value = value;
        input.dispatchEvent(new Event('input', { bubbles: true }));
        input.dispatchEvent(new Event('change', { bubbles: true }));
      }).catch(function () {
        // Keep native form usable even when the optional read is unavailable.
      });
    });
  }

  function schedule() {
    if (pending) return;
    pending = true;
    setTimeout(inspect, 0);
  }

  function init() {
    if (!document.body) return;
    new MutationObserver(schedule).observe(document.body, {
      childList: true,
      subtree: true,
      attributes: true,
      attributeFilter: ['action']
    });
    document.addEventListener('click', function (event) {
      if (event.target.closest && event.target.closest(ROOT)) schedule();
    }, true);
    schedule();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init, { once: true });
  } else {
    init();
  }
}());
