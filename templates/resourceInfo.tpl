{* Copyright (c) 2026 Ismael Cáceres-Correa. Affiliation: Realidad e Historia. AGPL-3.0-only. *}
<section class="sa-card sa-info">
    <h1>{translate key="plugins.pubIds.simplearkpubid.resolver.resourceInfo.title"}</h1>
    <p><a class="sa-link" href="{$simpleArkClassicErcUrl|escape}">{translate key="plugins.pubIds.simplearkpubid.info.classicErc"}</a></p>
    <p class="sa-info-title">{$simpleArkInfoMeta.title|escape}</p>
    {if $simpleArkInfoMeta.author}<p>{foreach from=$simpleArkInfoMeta.author item=a name=saAuthors}{if !$smarty.foreach.saAuthors.first}; {/if}{if $a.literal}{$a.literal|escape}{else}{$a.given|escape} {$a.family|escape}{/if}{/foreach}</p>{/if}
    {if $simpleArkInfoMeta.editor}<p><strong>{translate key="plugins.pubIds.simplearkpubid.info.role.editor"}:</strong> {foreach from=$simpleArkInfoMeta.editor item=a name=saeditor}{if !$smarty.foreach.saeditor.first}; {/if}{if $a.literal}{$a.literal|escape}{else}{$a.given|escape} {$a.family|escape}{/if}{/foreach}</p>{/if}
    {if $simpleArkInfoMeta.translator}<p><strong>{translate key="plugins.pubIds.simplearkpubid.info.role.translator"}:</strong> {foreach from=$simpleArkInfoMeta.translator item=a name=satranslator}{if !$smarty.foreach.satranslator.first}; {/if}{if $a.literal}{$a.literal|escape}{else}{$a.given|escape} {$a.family|escape}{/if}{/foreach}</p>{/if}
    {if $simpleArkInfoMeta['container-title']}<p>{$simpleArkInfoMeta['container-title']|escape}{if $simpleArkInfoMeta.volume} · {$simpleArkInfoMeta.volume|escape}{/if}{if $simpleArkInfoMeta.issue} ({$simpleArkInfoMeta.issue|escape}){/if}{if $simpleArkInfoMeta.page} · {$simpleArkInfoMeta.page|escape}{/if}</p>{/if}
    {if $simpleArkInfoMeta.publisher}<p>{$simpleArkInfoMeta.publisher|escape}{if $simpleArkInfoMeta['collection-title']} · {$simpleArkInfoMeta['collection-title']|escape}{/if}</p>{/if}
    {if $simpleArkInfoMeta.ISBN}<p>ISBN: {$simpleArkInfoMeta.ISBN|escape}</p>{/if}
    {if $simpleArkInfoMeta.version}<p>{translate key="plugins.pubIds.simplearkpubid.info.version"}: {$simpleArkInfoMeta.version|escape}</p>{/if}
    <p><strong>ARK:</strong> <a href="{$simpleArkInfoMeta.URL|escape}">{$simpleArkInfoMeta.URL|escape}</a></p>
    {if $simpleArkInfoMeta.DOI}<p><strong>DOI:</strong> <a href="https://doi.org/{$simpleArkInfoMeta.DOI|escape}">{$simpleArkInfoMeta.DOI|escape}</a></p>{/if}
    {if $simpleArkInfo.requestedArk != $simpleArkInfoMeta.id}<p>{translate key="plugins.pubIds.simplearkpubid.info.ancestor"} <code>{$simpleArkInfo.requestedArk|escape}</code></p>{/if}
    <p><a class="sa-link" href="{$simpleArkResourceUrl|escape}">{translate key="plugins.pubIds.simplearkpubid.resolver.resourceInfo.open"}</a></p>
</section>
<section class="sa-card sa-info">
    <h2>{translate key="plugins.pubIds.simplearkpubid.info.citation"}</h2>
    {if $simpleArkInfo.citation}
        {if $simpleArkInfo.styles}<nav class="sa-info-links" aria-label="{translate key="plugins.pubIds.simplearkpubid.info.styles"}">{foreach from=$simpleArkInfo.styles item=style}<a href="{$style.url|escape}" {if $style.id == $simpleArkInfo.selected}aria-current="page"{/if}>{$style.title|escape}</a>{/foreach}</nav>{/if}
        <div class="sa-info-citation">{$simpleArkInfo.citation nofilter}</div>
    {else}<p>{translate key="plugins.pubIds.simplearkpubid.info.citationUnavailable"}</p>{/if}
    <h3>{translate key="plugins.pubIds.simplearkpubid.info.export"}</h3>
    <nav class="sa-info-links" aria-label="{translate key="plugins.pubIds.simplearkpubid.info.export"}">{foreach from=$simpleArkInfoDownloads item=d}<a href="{$d.url|escape}">{$d.title|escape}</a>{/foreach}</nav>
</section>
<section class="sa-card sa-info">
    <h2>{translate key="plugins.pubIds.simplearkpubid.info.policy"}</h2>
    <p>{translate key="plugins.pubIds.simplearkpubid.info.policy.scope"}</p>
    {if $simpleArkInfo.policy.status == 'stale'}<p>{translate key="plugins.pubIds.simplearkpubid.info.policy.stale"}</p>{/if}
    {if $simpleArkInfoPolicy}<dl class="sa-policy">{foreach from=$simpleArkInfoPolicy item=p}<dt>{$p.original|escape}</dt>{if $p.description != $p.original}<dd>{$p.description|escape}</dd>{/if}{/foreach}</dl>
    {elseif $simpleArkInfo.policy.status == 'notReported'}<p>{translate key="plugins.pubIds.simplearkpubid.info.policy.notReported"}</p>
    {else}<p>{translate key="plugins.pubIds.simplearkpubid.info.policy.unavailable"}</p>{/if}
    {if $simpleArkInfo.policy.source}<p><a href="{$simpleArkInfo.policy.source|escape}">{translate key="plugins.pubIds.simplearkpubid.info.policy.source"}</a></p>{/if}
</section>

{if $simpleArkInfoSections}
    {foreach from=$simpleArkInfoSections item=saSection}
        <section class="sa-card sa-info sa-info-extension">
            <h2>{$saSection.title|escape}</h2>
            {foreach from=$saSection.paragraphs item=saParagraph}<p>{$saParagraph|escape}</p>{/foreach}
            {if $saSection.items}<ul>{foreach from=$saSection.items item=saItem}<li>
                {if $saItem.url}<a href="{$saItem.url|escape}">{$saItem.label|escape}</a>{else}<strong>{$saItem.label|escape}</strong>{/if}
                {if $saItem.text}<p>{$saItem.text|escape}</p>{/if}
            </li>{/foreach}</ul>{/if}
        </section>
    {/foreach}
{/if}
