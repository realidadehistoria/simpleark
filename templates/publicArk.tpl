{if $simpleArkPublicId}
<div class="item identifiers simplearkpubid_public" data-simpleark-publication-id="{$simpleArkPublicationId|escape}">
	<span class="simplearkpubid_idlogo simplearkpubid_idlogo--ark" aria-hidden="true"></span>
	<span class="label simplearkpubid_inline_label">ARK</span>
	<span class="value simplearkpubid_inline_value">
		<a href="{$simpleArkPublicUrl|escape}" rel="bookmark">{$simpleArkPublicId|escape}</a>
	</span>
</div>
{/if}
{if $simpleArkVorArkId}
<div class="item identifiers simplearkpubid_public simplearkpubid_vorark" data-simpleark-publication-id="{$simpleArkPublicationId|escape}">
    <span class="simplearkpubid_idlogo simplearkpubid_idlogo--ark" aria-hidden="true"></span>
    <span class="label simplearkpubid_inline_label">{translate key="plugins.pubIds.simplearkpubid.relation.vorArk"}</span>
    <span class="value simplearkpubid_inline_value">
        <a href="{$simpleArkVorArkUrl|escape}" rel="noopener noreferrer">{$simpleArkVorArkId|escape}</a>
    </span>
</div>
{/if}
