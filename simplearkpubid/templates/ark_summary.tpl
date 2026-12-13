{if $simpleArkTocArk && $simpleArkTocArkUrl}
<div class="simplearkpubid_toc" id="simpleark_toc_article-{$simpleArkTocArticleId|escape}">
	<span class="simplearkpubid_idlogo simplearkpubid_idlogo--{$simpleArkTocLogoModifier|default:'ark'|escape}" aria-hidden="true"></span><span class="simplearkpubid_label">{translate key="plugins.pubIds.simplearkpubid.readerDisplayName"}:</span>
	<a class="simplearkpubid_link" href="{$simpleArkTocArkUrl|escape}">{$simpleArkTocArk|escape}</a>
</div>
{/if}
