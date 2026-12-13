(function () {
  "use strict";

  var ARK_ID = "pub-id::ark";
  var EXCLUDED_CONTEXTS = ".references, .ref-list, .citation, .csl-entry, .article-references, .cmp_references, .aitd-publication-block";

  function isExcluded(element) {
    return !!(element && element.closest && element.closest(EXCLUDED_CONTEXTS));
  }

  function isDoiLink(link) {
    if (!link || isExcluded(link)) return false;
    var href = (link.getAttribute("href") || "").trim();
    return /^https?:\/\/(?:dx\.)?doi\.org\//i.test(href);
  }

  function isArkLink(link) {
    if (!link || isExcluded(link) || link.getAttribute("id") !== ARK_ID) return false;
    var href = (link.getAttribute("href") || "").trim();
    return /(?:^|\/)ark:\/?[A-Za-z0-9]{1,32}\//i.test(href);
  }

  function getArkLogoKind(link) {
    if (!link) return "ark";
    var host = (link.hostname || "").toLowerCase().replace(/\.$/, "");
    return host === "id.caicyt.gov.ar" ? "arkcaicyt" : "ark";
  }

  function findLink(container, type) {
    if (!container || !container.querySelectorAll) return null;
    var selector = type === "doi"
      ? 'a[href*="doi.org"], a[href*="dx.doi.org"]'
      : 'a[id="' + ARK_ID + '"]';
    var links = container.querySelectorAll(selector);
    for (var i = 0; i < links.length; i++) {
      if ((type === "doi" && isDoiLink(links[i])) || (type === "ark" && isArkLink(links[i]))) {
        return links[i];
      }
    }
    return null;
  }

  function articleRoot(unit) {
    if (!unit || !unit.closest) return document;
    return unit.closest(".obj_article_details")
      || unit.closest(".article-details")
      || unit.closest(".page_article")
      || unit.closest("article")
      || unit.closest("main")
      || document;
  }

  function findExactDoiUnit(root, selector) {
    var scopes = root === document ? [document] : [root, document];
    for (var s = 0; s < scopes.length; s++) {
      var units = scopes[s].querySelectorAll(selector);
      for (var i = 0; i < units.length; i++) {
        var link = findLink(units[i], "doi");
        if (link) return { unit: units[i], link: link };
      }
    }
    return null;
  }

  /**
   * Locate only the identifier containers emitted by the two supported themes.
   * DOI links in references, tables, certificates, or arbitrary page content
   * are never eligible.
   */
  function findDefaultPair() {
    var arkLinks = document.querySelectorAll('section.item.pubid a[id="' + ARK_ID + '"]');
    for (var i = 0; i < arkLinks.length; i++) {
      var arkLink = arkLinks[i];
      var arkUnit = arkLink.closest("section.item.pubid");
      if (!arkUnit || !isArkLink(arkLink)) continue;
      var root = articleRoot(arkUnit);
      var doi = findExactDoiUnit(root, "section.item.doi");
      return {
        theme: "default",
        root: root,
        arkUnit: arkUnit,
        arkLink: arkLink,
        doiUnit: doi ? doi.unit : null,
        doiLink: doi ? doi.link : null
      };
    }
    return null;
  }

  function findHealthSciencesPair() {
    var arkLinks = document.querySelectorAll('.article-details-block.article-details-pubid a[id="' + ARK_ID + '"]');
    for (var i = 0; i < arkLinks.length; i++) {
      var arkLink = arkLinks[i];
      var arkUnit = arkLink.closest(".article-details-block.article-details-pubid");
      if (!arkUnit || !isArkLink(arkLink)) continue;
      var root = articleRoot(arkUnit);
      var doi = findExactDoiUnit(root, ".article-details-doi.large-screen");
      return {
        theme: "healthSciences",
        root: root,
        arkUnit: arkUnit,
        arkLink: arkLink,
        doiUnit: doi ? doi.unit : null,
        doiLink: doi ? doi.link : null
      };
    }
    return null;
  }

  function findPair() {
    return findDefaultPair() || findHealthSciencesPair();
  }

  function findTitle(root) {
    var selectors = [
      ".page_title",
      ".article-details-title",
      ".article-details__title",
      ".obj_article_details .title",
      ".cmp_article_details .title"
    ];
    for (var i = 0; i < selectors.length; i++) {
      var title = root.querySelector ? root.querySelector(selectors[i]) : null;
      if (!title) title = document.querySelector(selectors[i]);
      if (title) return title;
    }
    return document.querySelector("main h1") || document.querySelector("h1");
  }

  function addLogo(link, kind) {
    if (!link || !link.parentNode) return;
    var parent = link.parentNode;
    var logoKind = kind === "ark" ? getArkLogoKind(link) : kind;
    var existing = kind === "ark"
      ? parent.querySelector(".simplearkpubid_idlogo--ark, .simplearkpubid_idlogo--arkcaicyt")
      : parent.querySelector(".simplearkpubid_idlogo--" + logoKind);
    if (existing) {
      if (kind === "ark") {
        existing.classList.remove("simplearkpubid_idlogo--ark", "simplearkpubid_idlogo--arkcaicyt");
        existing.classList.add("simplearkpubid_idlogo--" + logoKind);
      }
      return;
    }
    var logo = document.createElement("span");
    logo.className = "simplearkpubid_idlogo simplearkpubid_idlogo--" + logoKind;
    logo.setAttribute("aria-hidden", "true");
    parent.insertBefore(logo, link);
  }

  function hideUnit(unit) {
    if (!unit) return;
    unit.classList.add("simplearkpubid_hidden_original");
    unit.style.display = "none";
  }

  function promoteArkWithoutDoi(pair) {
    if (!pair || !pair.arkUnit || !pair.arkLink) return;
    if (document.querySelector(".simplearkpubid_primary_arkblock")) return;

    var title = findTitle(pair.root);
    if (!title || !title.parentNode) return;

    var block = document.createElement("div");
    block.className = "simplearkpubid_primary_arkblock";

    var logo = document.createElement("span");
    logo.className = "simplearkpubid_idlogo simplearkpubid_idlogo--" + getArkLogoKind(pair.arkLink);
    logo.setAttribute("aria-hidden", "true");
    block.appendChild(logo);

    var link = pair.arkLink.cloneNode(true);
    link.classList.add("simplearkpubid_primary_arklink");
    block.appendChild(link);
    title.parentNode.insertBefore(block, title.nextSibling);
    hideUnit(pair.arkUnit);
  }

  function swapUnits(first, second) {
    if (!first || !second || !first.parentNode || !second.parentNode || first === second) return false;
    var firstMarker = document.createComment("simplearkpubid-primary-slot");
    var secondMarker = document.createComment("simplearkpubid-secondary-slot");
    first.parentNode.insertBefore(firstMarker, first);
    second.parentNode.insertBefore(secondMarker, second);
    firstMarker.parentNode.replaceChild(second, firstMarker);
    secondMarker.parentNode.replaceChild(first, secondMarker);
    return true;
  }

  function setExternalHeading(pair, text) {
    var heading = null;
    if (pair.theme === "default") {
      heading = pair.doiUnit.querySelector(".label");
    } else {
      heading = pair.doiUnit.querySelector(".simplearkpubid_external_heading");
      if (!heading) {
        heading = document.createElement("h2");
        heading.className = "article-details-heading simplearkpubid_external_heading";
        pair.doiUnit.insertBefore(heading, pair.doiUnit.firstChild);
      }
    }
    if (heading) heading.textContent = text;
  }

  function decorateSwappedPair(pair) {
    pair.arkUnit.classList.add("simplearkpubid_primary_ark_unit");
    pair.doiUnit.classList.add("simplearkpubid_secondary_doi_unit");
    addLogo(pair.arkLink, "ark");
    addLogo(pair.doiLink, "doi");
    setExternalHeading(pair, window.simplearkpubidExternalOption || "External option");
  }

  function reorderArticleIdentifiers() {
    var pair = findPair();
    if (!pair || !pair.arkLink) return;

    if (pair.arkUnit.classList.contains("simplearkpubid_primary_ark_unit")) return;

    if (!pair.doiUnit || !pair.doiLink) {
      promoteArkWithoutDoi(pair);
      return;
    }

    if (swapUnits(pair.doiUnit, pair.arkUnit)) {
      decorateSwappedPair(pair);
    }
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", reorderArticleIdentifiers);
  } else {
    reorderArticleIdentifiers();
  }
})();
