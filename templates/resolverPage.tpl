{**
 * Copyright (c) 2026 Ismael Cáceres-Correa.
 * Affiliation: Realidad e Historia. AGPL-3.0-only.
 * Public local-resolver pages rendered inside the active OPS server theme.
 *}
{include file="frontend/components/header.tpl" pageTitleTranslated=$simpleArkPageTitle}

<div class="page page_simpleark sa-resolver" data-simpleark-page="{$simpleArkPageType|escape}">
	<div class="sa-shell">
		<div class="sa-brand">
			<img src="{$simpleArkLogoUrl|escape}" alt="Simple ARK" class="sa-logo">
			{if $simpleArkPageType == 'status'}
				<span class="sa-pill sa-pill--ok"><span class="sa-dot" aria-hidden="true"></span>{translate key="plugins.pubIds.simplearkpubid.resolver.operational"}</span>
			{elseif $simpleArkPageType == 'notFound'}
				<span class="sa-pill sa-pill--error"><span class="sa-dot" aria-hidden="true"></span>{translate key="plugins.pubIds.simplearkpubid.resolver.notFound.badge"}</span>
			{/if}
		</div>

		{if $simpleArkPageType == 'status'}
			<section class="sa-card sa-hero">
				<h1>{translate key="plugins.pubIds.simplearkpubid.resolver.serviceStatus"}</h1>
				<p>{$simpleArkStatusMessage|escape}</p>
			</section>
			<section class="sa-card">
				<h2>{translate key="plugins.pubIds.simplearkpubid.resolver.localRoute"}</h2>
				<p>{translate key="plugins.pubIds.simplearkpubid.resolver.status.routeHelp"}</p>
				<code class="sa-endpoint">{$simpleArkResolverUrl|escape}</code>
			</section>
		{elseif $simpleArkPageType == 'notFound'}
			<section class="sa-card sa-centered">
				<h1>{translate key="plugins.pubIds.simplearkpubid.resolver.notFound.title"}</h1>
				<code class="sa-ark">{$simpleArkArk|escape}</code>
				<p>{translate key="plugins.pubIds.simplearkpubid.resolver.notFound.message"}</p>
			</section>
		{elseif $simpleArkPageType == 'query'}
            {include file=$simpleArkQueryTemplate}
        {elseif $simpleArkPageType == 'resourceInfo'}
			{include file=$simpleArkResourceInfoTemplate}
		{else}
			<section class="sa-card sa-centered">
				<h1>{translate key="plugins.pubIds.simplearkpubid.resolver.information.title"}</h1>
				<p>{$simpleArkInformationMessage|escape}</p>
				<code class="sa-endpoint">{$simpleArkResolverUrl|escape}</code>
				<p><a class="sa-link" href="{$simpleArkStatusUrl|escape}">{translate key="plugins.pubIds.simplearkpubid.resolver.serviceStatus"}</a></p>
			</section>
		{/if}
	</div>

	{if $simpleArkShowCredit}
		<footer class="sa-footer">
			<div>{$simpleArkCreditLine1|escape}</div>
			<div>{$simpleArkCreditLine2|escape}</div>
		</footer>
	{/if}
</div>

{include file="frontend/components/footer.tpl"}
