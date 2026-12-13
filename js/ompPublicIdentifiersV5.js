(function () {
  "use strict";

  var cfg = window.simpleArkOmp || {};

  function isExternalDoi(link) {
    var value = ((link && (link.getAttribute("href") || link.textContent)) || "").toLowerCase();
    return /10\.5281\/|10\.48550\/arxiv|10\.2139\/ssrn|10\.31219\/osf\.io|10\.20944\/preprints|10\.1590\/scielopreprints|10\.1101\//.test(value);
  }

  function normalizeDoi(value) {
    return (value || "")
      .toLowerCase()
      .replace(/^https?:\/\/(?:dx\.)?doi\.org\//, "")
      .replace(/^doi:\s*/, "")
      .replace(/[?#].*$/, "")
      .replace(/\/+$/, "")
      .trim();
  }

  function chapterBindingByDoi(value) {
    var doi = normalizeDoi(value);
    if (!doi) return null;
    var chapters = cfg.chapters || {};
    var keys = Object.keys(chapters);
    for (var i = 0; i < keys.length; i++) {
      var binding = chapters[keys[i]];
      if (binding && normalizeDoi(binding.doi) === doi) return binding;
    }
    return null;
  }

  function normalizeLabel(value) {
    return (value || "")
      .toLowerCase()
      .replace(/\s+/g, " ")
      .replace(/[.:;,]+$/g, "")
      .trim();
  }

  function chapterBindingByLabel(value) {
    var label = normalizeLabel(value);
    if (!label) return null;
    var chapters = cfg.chapters || {};
    var keys = Object.keys(chapters);
    var seen = [];
    for (var i = 0; i < keys.length; i++) {
      var binding = chapters[keys[i]];
      if (!binding || seen.indexOf(binding.ark) !== -1) continue;
      seen.push(binding.ark);
      var titles = binding.titles || [];
      for (var j = 0; j < titles.length; j++) {
        if (normalizeLabel(titles[j]) === label) return binding;
      }
    }
    return null;
  }

  function logo(type) {
    var el = document.createElement("span");
    el.className = "simplearkpubid_idlogo " + type;
    el.setAttribute("aria-hidden", "true");
    return el;
  }

  function addDoiLogo(doiBlock) {
    if (!doiBlock) return;
    var link = doiBlock.querySelector('a[href*="doi.org"], a[href*="dx.doi.org"]');
    if (link) {
      var doi = normalizeDoi(link.getAttribute("href") || link.textContent);
      if (doi) link.textContent = doi;
      if (isExternalDoi(link)) {
        link.target = "_blank";
        link.rel = "noopener noreferrer";
      }
    }
    if (doiBlock.querySelector(".simplearkpubid_idlogo--doi")) return;
    var value = doiBlock.querySelector(".value") || doiBlock;
    value.insertBefore(logo("simplearkpubid_idlogo--doi"), value.firstChild);
  }

  function arkBlock(binding, compact) {
    var block = document.createElement("div");
    block.className = compact ? "simplearkpubid_toc" : "item identifiers simplearkpubid_public";
    var value = document.createElement("div");
    value.className = compact ? "simplearkpubid_toc_value" : "value";
    value.appendChild(logo(cfg.arkLogoClass || "simplearkpubid_idlogo--ark"));
    if (!compact) {
      var label = document.createElement("span");
      label.className = "label simplearkpubid_inline_label";
      label.textContent = "ARK:";
      value.appendChild(label);
    }
    var a = document.createElement("a");
    a.href = binding.url;
    a.rel = "bookmark";
    a.textContent = binding.ark;
    value.appendChild(a);
    block.appendChild(value);
    return block;
  }

  function markExternalDoi(doiBlock) {
    if (!doiBlock || doiBlock.querySelector(".simplearkpubid_external_label")) return;
    var value = doiBlock.querySelector(".value") || doiBlock;
    var label = document.createElement("span");
    label.className = "simplearkpubid_external_label";
    label.textContent = (cfg.externalOption || "External option") + ": ";
    var doiLogo = value.querySelector(".simplearkpubid_idlogo--doi");
    value.insertBefore(label, doiLogo ? doiLogo.nextSibling : value.firstChild);
  }

  function inlineDoiLabel(doiBlock) {
    if (!doiBlock) return;
    var value = doiBlock.querySelector(".value") || doiBlock;
    var label = null;
    for (var i = 0; i < doiBlock.children.length; i++) {
      if (doiBlock.children[i].classList.contains("label")) {
        label = doiBlock.children[i];
        break;
      }
    }
    if (!label || label.parentNode === value) return;
    label.classList.add("simplearkpubid_inline_label");
    var doiLogo = value.querySelector(".simplearkpubid_idlogo--doi");
    value.insertBefore(label, doiLogo ? doiLogo.nextSibling : value.firstChild);
  }

  function removeCompactDoiLabel(doiBlock) {
    if (!doiBlock) return;
    for (var i = 0; i < doiBlock.childNodes.length; i++) {
      var node = doiBlock.childNodes[i];
      if (node.nodeType === Node.TEXT_NODE && /DOI\s*:/i.test(node.nodeValue || "")) {
        node.nodeValue = (node.nodeValue || "").replace(/DOI\s*:\s*/gi, "");
      }
    }
  }

  function groupIdentifierPair(arkBlock, doiBlock) {
    if (!arkBlock || !doiBlock || arkBlock.parentNode !== doiBlock.parentNode) return;
    if (arkBlock.closest(".simplearkpubid_identifier_group")) return;

    var parent = arkBlock.parentNode;
    var arkFirst = !!(arkBlock.compareDocumentPosition(doiBlock) & Node.DOCUMENT_POSITION_FOLLOWING);
    var first = arkFirst ? arkBlock : doiBlock;
    var second = arkFirst ? doiBlock : arkBlock;
    var group = document.createElement("div");
    group.className = "simplearkpubid_identifier_group";
    parent.insertBefore(group, first);
    group.appendChild(first);
    group.appendChild(second);
  }

  function insertIdentifier(root, binding, title, doiBlock, compact) {
    if (!root || !binding || root.querySelector(":scope > .simplearkpubid_public, :scope > .simplearkpubid_toc")) return;
    var block = arkBlock(binding, compact);
    var doiLink = doiBlock && doiBlock.querySelector('a[href*="doi.org"], a[href*="dx.doi.org"]');
    addDoiLogo(doiBlock);
    if (doiBlock) {
      block.classList.add("simplearkpubid_identifier_pair");
      doiBlock.classList.add("simplearkpubid_identifier_pair");
    }
    if (doiLink && isExternalDoi(doiLink)) {
      markExternalDoi(doiBlock);
      doiBlock.parentNode.insertBefore(block, doiBlock);
    } else if (doiBlock) {
      doiBlock.parentNode.insertBefore(block, doiBlock.nextSibling);
    } else if (title) {
      title.parentNode.insertBefore(block, title.nextSibling);
    }
    if (compact) {
      removeCompactDoiLabel(doiBlock);
    } else {
      inlineDoiLabel(doiBlock);
    }
    if (!compact && doiBlock) {
      groupIdentifierPair(block, doiBlock);
    }
  }

  function pathKey(href, kind) {
    var match = (href || "").match(kind === "chapter" ? /\/chapter\/([^/?#]+)/ : /\/book\/([^/?#]+)/);
    return match ? decodeURIComponent(match[1]) : "";
  }

  function renderFullObject() {
    var root = document.querySelector(".obj_monograph_full");
    if (!root || root.querySelector(".simplearkpubid_public")) return;
    var chapterPage = root.classList.contains("obj_chapter");
    var key = "";
    if (chapterPage) {
      key = pathKey(window.location.pathname, "chapter");
    } else {
      key = pathKey(window.location.pathname, "book");
    }
    var binding = cfg.current || (cfg.exactPage ? null : chapterPage ? (cfg.chapters || {})[key] : (cfg.books || {})[key]);
    if (!binding) return;
    var header = root.querySelector(".main_entry") || root;
    insertIdentifier(
      header,
      binding,
      root.querySelector("h1.title"),
      header.querySelector(".item.doi"),
      false
    );
  }

  function renderChapterList() {
    document.querySelectorAll(".obj_monograph_full .item.chapters li").forEach(function (row) {
      var link = row.querySelector('a[href*="/chapter/"]');
      var binding = link && (cfg.chapters || {})[pathKey(link.href, "chapter")];
      if (!binding) return;
      insertIdentifier(row, binding, row.querySelector(".title"), row.querySelector(".doi"), true);
    });
  }

  function renderSummaries() {
    document.querySelectorAll(".obj_monograph_summary").forEach(function (summary) {
      var link = summary.querySelector('.title a[href*="/book/"]');
      var binding = link && (cfg.books || {})[pathKey(link.href, "book")];
      if (!binding) return;
      insertIdentifier(summary, binding, summary.querySelector(".title"), summary.querySelector(".doi"), true);
    });
  }

  function renderPublicationFormats() {
    document.querySelectorAll(".obj_monograph_full .entry_details .item.publication_format").forEach(function (format) {
      var doiBlock = format.querySelector(".sub_item.pubid a[href*=\"doi.org\"], .sub_item.pubid a[href*=\"dx.doi.org\"]");
      if (!doiBlock) return;
      var doiContainer = doiBlock.closest(".sub_item.pubid");
      if (!doiContainer) return;
      var externalDoi = isExternalDoi(doiBlock);
      var shortDoi = normalizeDoi(doiBlock.getAttribute("href") || doiBlock.textContent);
      if (shortDoi) doiBlock.textContent = shortDoi;

      /* An editorial DOI remains the sole identifier in this compact block. */
      if (!externalDoi) return;
      doiBlock.target = "_blank";
      doiBlock.rel = "noopener noreferrer";

      /* For repository/preprint DOIs, replace the DOI with the chapter ARK.
         This lateral block intentionally has no logo. */
      var binding = chapterBindingByDoi(doiBlock.href || doiBlock.textContent);
      if (!binding) {
        var heading = format.querySelector(".item_heading.format .label");
        binding = chapterBindingByLabel(heading ? heading.textContent : "");
      }
      if (!binding) return;
      var label = doiContainer.querySelector(".label");
      var value = doiContainer.querySelector(".value");
      if (label) label.textContent = "ARK:";
      if (value) {
        while (value.firstChild) value.removeChild(value.firstChild);
        var arkLink = document.createElement("a");
        arkLink.href = binding.url;
        arkLink.rel = "bookmark";
        arkLink.textContent = binding.ark;
        value.appendChild(arkLink);
      }
      doiContainer.classList.add("simplearkpubid_format_ark");
    });
  }

  function render() {
    renderFullObject();
    renderChapterList();
    renderSummaries();
    renderPublicationFormats();
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", render);
  } else {
    render();
  }
})();
