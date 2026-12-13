{* Copyright (c) 2026 Ismael Cáceres-Correa. GPL-2.0-only. *}
<section class="sa-card">
    <h1>{translate key="plugins.pubIds.simplearkpubid.resolver.query.title"}</h1>
    <p><code>{$simpleArkQueryData.requestedArk|escape}</code></p>
    {if !empty($simpleArkQueryData.versionFallback)}
        <p role="status"><strong>{translate key="plugins.pubIds.simplearkpubid.resolver.query.fallback"}</strong></p>
        <p>{translate key="plugins.pubIds.simplearkpubid.resolver.query.requested"}: {$simpleArkQueryData.requestedVersion|escape} · {translate key="plugins.pubIds.simplearkpubid.resolver.query.version"}: {$simpleArkQueryData.version|escape}</p>
    {/if}
    {if $simpleArkQueryData.ark != $simpleArkQueryData.requestedArk}<p>{translate key="plugins.pubIds.simplearkpubid.resolver.query.effective"}: <code>{$simpleArkQueryData.ark|escape}</code></p>{/if}
    <p><a href="{$simpleArkQueryData.target|escape}">{translate key="plugins.pubIds.simplearkpubid.resolver.resourceInfo.open"}</a></p>
    {if !empty($simpleArkQueryData.versionsUnavailable)}<p>{translate key="plugins.pubIds.simplearkpubid.resolver.query.versionsUnavailable"}</p>{/if}
    {if isset($simpleArkQueryData.versions)}
        <h2>{translate key="plugins.pubIds.simplearkpubid.resolver.query.versions"}</h2>
        {if $simpleArkQueryData.versions}<ul>{foreach from=$simpleArkQueryData.versions item=v}<li>{$v.version|escape}: <a href="{$v.url|escape}">{if $v.ark}{$v.ark|escape}{else}{$v.selector|escape}{/if}</a></li>{/foreach}</ul>{else}<p>—</p>{/if}
    {/if}
    {if isset($simpleArkQueryData.representations)}
        <h2>{translate key="plugins.pubIds.simplearkpubid.resolver.query.formats"}</h2>
        {if $simpleArkQueryData.representations}<ul>{foreach from=$simpleArkQueryData.representations item=r}<li>{foreach from=$r.formats item=f}<code>.{$f|escape}</code> {/foreach}{if $r.language}<code>.{$r.language|escape}</code> {/if}{if $r.path}<code>{$r.path|escape}</code> {/if}{$r.mime|escape}</li>{/foreach}</ul>{else}<p>—</p>{/if}
    {/if}
    {if isset($simpleArkQueryData.languages)}
        <h2>{translate key="plugins.pubIds.simplearkpubid.resolver.query.languages"}</h2>
        <p>{foreach from=$simpleArkQueryData.languages item=l}<code>.{$l|escape}</code> {foreachelse}—{/foreach}</p>
        <p>{translate key="plugins.pubIds.simplearkpubid.resolver.query.uiLanguages"}: {foreach from=$simpleArkQueryData.uiLanguages item=l}<code>.{$l|escape}</code> {/foreach}</p>
    {/if}
    {if $simpleArkQueryData.operation == 'partof' || !empty($simpleArkQueryData.partof)}
        <h2>{translate key="plugins.pubIds.simplearkpubid.resolver.query.partof"}</h2>
        {if !empty($simpleArkQueryData.partof)}
            <p><a href="{$simpleArkQueryData.partof.url|escape}">{if $simpleArkQueryData.partof.ark}{$simpleArkQueryData.partof.ark|escape}{elseif !empty($simpleArkQueryData.partof.title)}{$simpleArkQueryData.partof.title|escape}{else}{$simpleArkQueryData.partof.url|escape}{/if}</a></p>
            {if isset($simpleArkQueryData.partof.year)}<p>{$simpleArkQueryData.partof.volume|escape} ({$simpleArkQueryData.partof.number|escape}) · {$simpleArkQueryData.partof.year|escape}</p>{/if}
            {if isset($simpleArkQueryData.partof.version)}<p>{translate key="plugins.pubIds.simplearkpubid.resolver.query.version"}: {$simpleArkQueryData.partof.version|escape}</p>{/if}
        {else}<p>—</p>{/if}
    {/if}
    {if !empty($simpleArkQueryData.inflexions)}
        <p>{foreach from=$simpleArkQueryData.inflexions item=inf}<code>{if $inf != '?' && $inf != '??'}?{/if}{$inf|escape}</code> {/foreach}</p>
    {/if}
</section>
