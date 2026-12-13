{** Copyright (c) 2026 Ismael Cáceres-Correa. AGPL-3.0-only. **}
<link rel="stylesheet" href="{$simpleArkHelpCss|escape}" media="all">
<script src="{$simpleArkHelpJs|escape}" defer></script>
<div class="pkp_block simpleark-public-help">
  <button type="button" class="sa-help-open" aria-haspopup="dialog" aria-controls="sa-help-dialog" aria-expanded="false">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="9.5"/><path d="M12 11v6" stroke-linecap="round"/><circle cx="12" cy="7.5" r=".8" fill="currentColor" stroke="none"/></svg>
    <span>{translate key="plugins.pubIds.simplearkpubid.publicHelp.title"}</span>
  </button>
  <dialog class="sa-help-dialog" id="sa-help-dialog" aria-labelledby="sa-help-title" aria-modal="true">
    <div class="sa-help-header">
      <h2 class="sa-help-title" id="sa-help-title" tabindex="-1">{translate key="plugins.pubIds.simplearkpubid.publicHelp.title"}</h2>
      <button type="button" class="sa-help-close">
        <span>{translate key="plugins.pubIds.simplearkpubid.publicHelp.close"}</span>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="m6 6 12 12M18 6 6 18"/></svg>
      </button>
    </div>
    <div class="sa-help-scroll">
      <div class="sa-help-document">
    <p class="sa-help-intro">{translate key="plugins.pubIds.simplearkpubid.publicHelp.introBefore"} <img class="sa-help-logo" src="{$simpleArkHelpLogo|escape}" alt="Simple ARK">{translate key="plugins.pubIds.simplearkpubid.publicHelp.introAfter"}</p>
    <h3>{translate key="plugins.pubIds.simplearkpubid.publicHelp.discovery"}</h3>
    <p>{translate key="plugins.pubIds.simplearkpubid.publicHelp.discoveryText"}</p>
    <dl>
    <dt><code dir="ltr">?all</code></dt><dd>{translate key="plugins.pubIds.simplearkpubid.publicHelp.all"}</dd>
    <dt><code dir="ltr">?formats</code></dt><dd>{translate key="plugins.pubIds.simplearkpubid.publicHelp.formats"}</dd>
    <dt><code dir="ltr">?languages</code></dt><dd>{translate key="plugins.pubIds.simplearkpubid.publicHelp.languages"}</dd>
    <dt><code dir="ltr">?versions</code></dt><dd>{translate key="plugins.pubIds.simplearkpubid.publicHelp.versions"}</dd>
    </dl>
    <h3>{translate key="plugins.pubIds.simplearkpubid.publicHelp.representations"}</h3>
    <p>{translate key="plugins.pubIds.simplearkpubid.publicHelp.representationsText"}</p>
    <dl>
    <dt><code dir="ltr">.pdf</code></dt><dd>{translate key="plugins.pubIds.simplearkpubid.publicHelp.pdf"}</dd>
    <dt><code dir="ltr">.xml</code></dt><dd>{translate key="plugins.pubIds.simplearkpubid.publicHelp.xml"}</dd>
    <dt><code dir="ltr">.es.pdf</code></dt><dd>{translate key="plugins.pubIds.simplearkpubid.publicHelp.esPdf"}</dd>
    <dt><code dir="ltr">.en.html</code></dt><dd>{translate key="plugins.pubIds.simplearkpubid.publicHelp.enHtml"}</dd>
    <dt><code dir="ltr">.ptbr.pdf</code></dt><dd>{translate key="plugins.pubIds.simplearkpubid.publicHelp.ptPdf"}</dd>
    </dl>
    <p>{translate key="plugins.pubIds.simplearkpubid.publicHelp.newRepresentations"}</p>
    <h3>{translate key="plugins.pubIds.simplearkpubid.publicHelp.versionTitle"}</h3>
    <p>{translate key="plugins.pubIds.simplearkpubid.publicHelp.versionText"}</p>
    <dl>
    <dt><code dir="ltr">.1, .2…</code></dt><dd>{translate key="plugins.pubIds.simplearkpubid.publicHelp.number"}</dd>
    <dt><code dir="ltr">.current</code></dt><dd>{translate key="plugins.pubIds.simplearkpubid.publicHelp.current"}</dd>
    <dt><code dir="ltr">.latest</code></dt><dd>{translate key="plugins.pubIds.simplearkpubid.publicHelp.latest"}</dd>
    <dt><code dir="ltr">.first</code></dt><dd>{translate key="plugins.pubIds.simplearkpubid.publicHelp.first"}</dd>
    <dt><code dir="ltr">.previous</code></dt><dd>{translate key="plugins.pubIds.simplearkpubid.publicHelp.previous"}</dd>
    <dt><code dir="ltr">.next</code></dt><dd>{translate key="plugins.pubIds.simplearkpubid.publicHelp.next"}</dd>
    </dl>
    <h3>{translate key="plugins.pubIds.simplearkpubid.publicHelp.information"}</h3>
    <dl>
    <dt><code dir="ltr">?info / ?cite</code></dt><dd>{translate key="plugins.pubIds.simplearkpubid.publicHelp.info"}</dd>
    <dt><code dir="ltr">?erc</code></dt><dd>{translate key="plugins.pubIds.simplearkpubid.publicHelp.erc"}</dd>
    <dt><code dir="ltr">?erc-support</code></dt><dd>{translate key="plugins.pubIds.simplearkpubid.publicHelp.ercSupport"}</dd>
    <dt><code dir="ltr">?partof</code></dt><dd>{translate key="plugins.pubIds.simplearkpubid.publicHelp.partof"}</dd>
    </dl>
    <h3>{translate key="plugins.pubIds.simplearkpubid.publicHelp.combinations"}</h3>
    <p>{translate key="plugins.pubIds.simplearkpubid.publicHelp.combineText"}</p>
    <p><code dir="ltr">ark:NAAN/name.es.current.xml</code></p>
    <p>{translate key="plugins.pubIds.simplearkpubid.publicHelp.combineExample"}</p>
    <section class="sa-help-equivalents" aria-labelledby="sa-help-equivalents-title">
      <h3 id="sa-help-equivalents-title">{translate key="plugins.pubIds.simplearkpubid.publicHelp.equivalents"}</h3>
      <p>{translate key="plugins.pubIds.simplearkpubid.publicHelp.equivalentText"}</p>
      <h4>{translate key="plugins.pubIds.simplearkpubid.publicHelp.equivalentInflexions"}</h4>
      <dl>
        <dt><code dir="ltr">?info</code></dt><dd><code dir="ltr">?information, ?informacion, ?informacao, ?cite, ?citation, ?cita, ?citacion, ?citacao</code></dd>
        <dt><code dir="ltr">?all</code></dt><dd><code dir="ltr">?todos, ?todas, ?tout, ?tous</code></dd>
        <dt><code dir="ltr">?versions</code></dt><dd><code dir="ltr">?versiones, ?versoes</code></dd>
        <dt><code dir="ltr">?formats</code></dt><dd><code dir="ltr">?formatos</code></dd>
        <dt><code dir="ltr">?languages</code></dt><dd><code dir="ltr">?idiomas, ?langues, ?linguas</code></dd>
        <dt><code dir="ltr">?partof</code></dt><dd><code dir="ltr">?part-of, ?ispartof, ?pertenece_a, ?pertence_a, ?belongs_to, ?fait_partie_de, ?pertenece, ?parte_de, ?pertence, ?belongs, ?partie_de</code></dd>
      </dl>
      <h4>{translate key="plugins.pubIds.simplearkpubid.publicHelp.equivalentLanguages"}</h4>
      <dl>
        <dt><code dir="ltr">.es</code></dt><dd><code dir="ltr">.spa, .spanish, .espanol, .castellano, .espanhol, .espagnol</code></dd>
        <dt><code dir="ltr">.en</code></dt><dd><code dir="ltr">.eng, .english, .ingles, .anglais</code></dd>
        <dt><code dir="ltr">.pt</code></dt><dd><code dir="ltr">.por, .portuguese, .portugues, .portugais</code></dd>
        <dt><code dir="ltr">.ptbr</code></dt><dd><code dir="ltr">.pt-br, .pt_BR, .brasil, .brazil, .brazilian-portuguese, .portugues-brasil</code></dd>
        <dt><code dir="ltr">.ptpt</code></dt><dd><code dir="ltr">.pt-pt, .pt_PT, .portugal</code></dd>
        <dt><code dir="ltr">.fr</code></dt><dd><code dir="ltr">.fra, .fre, .french, .frances, .francais</code></dd>
        <dt><code dir="ltr">.ar</code></dt><dd><code dir="ltr">.ara, .arabic, .arabe</code></dd>
      </dl>
      <h4>{translate key="plugins.pubIds.simplearkpubid.publicHelp.equivalentVersions"}</h4>
      <dl>
        <dt><code dir="ltr">.current</code></dt><dd><code dir="ltr">.actual, .atual, .actuel, .courant</code></dd>
        <dt><code dir="ltr">.latest</code></dt><dd><code dir="ltr">.last, .ultimo, .derniere, .dernier</code></dd>
        <dt><code dir="ltr">.first</code></dt><dd><code dir="ltr">.primero, .primera, .primeiro, .primeira, .premier, .premiere</code></dd>
        <dt><code dir="ltr">.previous</code></dt><dd><code dir="ltr">.prev, .anterior, .precedent</code></dd>
        <dt><code dir="ltr">.next</code></dt><dd><code dir="ltr">.siguiente, .seguinte, .proximo, .suivant</code></dd>
      </dl>
      <h4>{translate key="plugins.pubIds.simplearkpubid.publicHelp.equivalentFormats"}</h4>
      <dl>
        <dt><code dir="ltr">.xml</code></dt><dd><code dir="ltr">.jats</code></dd>
        <dt><code dir="ltr">.html</code></dt><dd><code dir="ltr">.htm</code></dd>
        <dt><code dir="ltr">.txt</code></dt><dd><code dir="ltr">.text, .texto</code></dd>
        <dt><code dir="ltr">.jpg</code></dt><dd><code dir="ltr">.jpeg</code></dd>
        <dt><code dir="ltr">.tif</code></dt><dd><code dir="ltr">.tiff</code></dd>
      </dl>
      <p><code dir="ltr">ark:NAAN/name.actual.espanol.jats</code><br><code dir="ltr">ark:NAAN/name.current.es.xml</code></p>
      <p>{translate key="plugins.pubIds.simplearkpubid.publicHelp.exampleEquivalent"}</p>
    </section>
      </div>
    </div>
  </dialog>
</div>
