(function () {
  'use strict';

  function insertAfter(node, referenceNode) {
    if (!node || !referenceNode || !referenceNode.parentNode) return;
    referenceNode.parentNode.insertBefore(node, referenceNode.nextSibling);
  }

  function normalizedLabel(item) {
    var label = item ? item.querySelector('.label') : null;
    return label
      ? label.textContent.replace(/\s+/g, ' ').replace(/:\s*$/, '').trim().toUpperCase()
      : '';
  }

  function removeGenericDuplicates() {
    document.querySelectorAll('.simplearkpubid_public').forEach(function (custom) {
      var scope = custom.closest('.obj_preprint_details') || document;
      scope.querySelectorAll('.item.pubid, .item.identifiers').forEach(function (item) {
        if (item === custom || item.classList.contains('simplearkpubid_public')) return;
        if (normalizedLabel(item) === 'ARK') item.remove();
      });
    });
  }

  function moveSummaryIdentifiers() {
    document.querySelectorAll('.obj_preprint_summary').forEach(function (summary) {
      var ark = summary.querySelector('.simplearkpubid_summary');
      var meta = summary.querySelector('.meta');
      if (!ark || !meta) return;

      var authors = meta.querySelector('.authors');
      if (authors) {
        insertAfter(ark, authors);
      } else {
        meta.insertBefore(ark, meta.firstChild);
      }
    });
  }

  function movePreprintIdentifiers() {
    document.querySelectorAll('.obj_preprint_details .simplearkpubid_public').forEach(function (ark) {
      var mainEntry = ark.closest('.main_entry');
      if (!mainEntry) return;

      var authors = mainEntry.querySelector('section.item.authors');
      if (authors) {
        insertAfter(ark, authors);
        return;
      }

      var firstMetadata = mainEntry.querySelector('section.item.keywords, section.item.abstract');
      if (firstMetadata) {
        mainEntry.insertBefore(ark, firstMetadata);
      } else {
        mainEntry.insertBefore(ark, mainEntry.firstChild);
      }
    });
  }

  function getPageLanguage() {
    var root = document.documentElement;
    var language = root.getAttribute('xml:lang') || root.getAttribute('lang') || 'en';
    return language.toLowerCase().split(/[-_]/)[0];
  }

  function rewritePublicationRelation() {
    var messages = {
      es: 'Este preprint se editó y publicó en',
      pt: 'Este preprint foi editado e publicado em',
      en: 'This preprint was edited and published at'
    };
    var message = messages[getPageLanguage()] || messages.en;

    document.querySelectorAll('.obj_preprint_details > .cmp_notification.notice').forEach(function (notification) {
      if (notification.getAttribute('data-simpleark-relation-rewritten') === 'true') return;

      var link = notification.querySelector('span.value a[href]');
      if (!link) return;

      var href = link.getAttribute('href');
      if (!href) return;

      var linkText = link.textContent.trim() || href;
      while (notification.firstChild) notification.removeChild(notification.firstChild);

      notification.appendChild(document.createTextNode(message + ' '));

      var value = document.createElement('span');
      value.className = 'value';

      var externalLink = document.createElement('a');
      externalLink.setAttribute('href', href);
      externalLink.setAttribute('target', '_blank');
      externalLink.textContent = linkText;

      value.appendChild(externalLink);
      notification.appendChild(value);
      notification.setAttribute('data-simpleark-relation-rewritten', 'true');
    });
  }

  function initialize() {
    removeGenericDuplicates();
    moveSummaryIdentifiers();
    movePreprintIdentifiers();
    rewritePublicationRelation();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initialize);
  } else {
    initialize();
  }
}());
