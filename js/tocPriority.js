(function () {
  "use strict";

  function reorderTocIdentifiers() {
    var label = (window.simplearkpubidExternalOption || "External option") + ": ";

    var articleSummaries = document.querySelectorAll(".article-summary");
    if (!articleSummaries || !articleSummaries.length) return;

    articleSummaries.forEach(function (articleSummary) {
      var arkBlock = articleSummary.querySelector(".simplearkpubid_toc");
      var title = articleSummary.querySelector(".article-summary-title");
      var doiBlock = articleSummary.querySelector(".article-summary-doi");

      // Always add a small DOI logo in TOC/listings when a DOI block exists.
      if (doiBlock && !doiBlock.querySelector('.simplearkpubid_idlogo--doi')) {
        var doiLogo = document.createElement('span');
        doiLogo.className = 'simplearkpubid_idlogo simplearkpubid_idlogo--doi';
        doiLogo.setAttribute('aria-hidden', 'true');
        doiBlock.insertBefore(doiLogo, doiBlock.firstChild);
      }

      if (arkBlock && title) {
        // Move ARK directly after title.
        if (title.nextSibling !== arkBlock) {
          articleSummary.insertBefore(arkBlock, title.nextSibling);
        }

        if (doiBlock) {
          // Add "External option" label once.
          if (!doiBlock.querySelector(".simplearkpubid_external_label")) {
            var span = document.createElement("span");
            span.className = "simplearkpubid_external_label";
            span.textContent = label;
            // Insert after the logo if present.
            var first = doiBlock.firstChild;
            if (first && first.classList && first.classList.contains('simplearkpubid_idlogo')) {
              doiBlock.insertBefore(span, first.nextSibling);
            } else {
              doiBlock.insertBefore(span, first);
            }
          }

          // Move DOI right after ARK.
          if (arkBlock.nextSibling !== doiBlock) {
            articleSummary.insertBefore(doiBlock, arkBlock.nextSibling);
          }
        }
      }
    });
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", reorderTocIdentifiers);
  } else {
    reorderTocIdentifiers();
  }
})();