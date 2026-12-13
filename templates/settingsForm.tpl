{**
 * Copyright (c) 2026 Ismael Cáceres-Correa. Affiliation: Realidad e Historia. AGPL-3.0-only.
 *
 * plugins/pubIds/simplearkpubid/templates/settingsForm.tpl
 *
 * Minimal settings form (step 1).
 *}

<script src="{$baseUrl}/plugins/pubIds/simplearkpubid/js/SimpleArkSettingsFormHandler.js?v=1.1.0.0"></script>
<script src="{$baseUrl}/plugins/pubIds/simplearkpubid/js/bulkActions.js"></script>
<link rel="stylesheet" href="{$baseUrl}/plugins/pubIds/simplearkpubid/styles/bulkActions.css?v=1.1.0.0" />
<script src="{$baseUrl}/plugins/pubIds/simplearkpubid/js/apiSettings.js?v=1.1.0.0"></script>
<script>
	$(function() {
		// Attach the form handler (prevents raw JSON output on submit).
		$('#simpleArkSettingsForm').pkpHandler('$.pkp.plugins.pubIds.simplearkpubid.js.SimpleArkSettingsFormHandler');
	});
</script>

{* Tabs use the existing OJS buttons and form styles; no standalone visual system. *}
<div class="simplearkpubid_settings_tabs">
	<div role="tablist" aria-label="{translate key="plugins.pubIds.simplearkpubid.manager.settings.tabs.label"}">
		<button type="button" id="simpleArkTabBasic" class="pkp_button pkp_button_primary" role="tab"
			aria-selected="true" aria-controls="simpleArkBasicPanel" tabindex="0">
			{translate key="plugins.pubIds.simplearkpubid.manager.settings.tabs.basic"}
		</button>
		<button type="button" id="simpleArkTabAdvanced" class="pkp_button" role="tab"
			aria-selected="false" aria-controls="simpleArkAdvancedPanel" tabindex="-1">
			{translate key="plugins.pubIds.simplearkpubid.manager.settings.tabs.advanced"}
		</button>
        <button type="button" id="simpleArkTabShoulders" class="pkp_button" role="tab"
            aria-selected="false" aria-controls="simpleArkShouldersPanel" tabindex="-1">
            {translate key="plugins.pubIds.simplearkpubid.manager.settings.tabs.shoulders"}
        </button>
	</div>

<form class="pkp_form" id="simpleArkSettingsForm" method="post" action="{url router=PKP\core\PKPApplication::ROUTE_COMPONENT op="manage" category="pubIds" plugin=$pluginName verb="save"}">
	{csrf}
	{include file="common/formErrors.tpl"}
    <section id="simpleArkBasicPanel" role="tabpanel" aria-labelledby="simpleArkTabBasic">
	<p class="pkp_help">{translate key="plugins.pubIds.simplearkpubid.manager.settings.arkInfo"}</p>
    {if isset($arkUniquenessConflictCount)}
        {if $arkUniquenessConflictCount > 0}
            <div class="pkp_notification" role="alert">
                <p><strong>{translate key="plugins.pubIds.simplearkpubid.manager.settings.uniqueness.conflicts" count=$arkUniquenessConflictCount}</strong></p>
                <p>{translate key="plugins.pubIds.simplearkpubid.manager.settings.uniqueness.review"}</p>
                {if $arkUniquenessConflictExamples}
                    <ul>
                        {foreach from=$arkUniquenessConflictExamples item=conflictArk}
                            <li><code>{$conflictArk|escape}</code></li>
                        {/foreach}
                    </ul>
                {/if}
            </div>
        {elseif $arkUniquenessConflictCount < 0}
            <p class="pkp_help" role="status">{translate key="plugins.pubIds.simplearkpubid.manager.settings.uniqueness.unavailable"}</p>
        {else}
            <p class="pkp_help">{translate key="plugins.pubIds.simplearkpubid.manager.settings.uniqueness.clear"}</p>
        {/if}
    {/if}


	{fbvFormArea id="arkObjectsFormArea"}
		{fbvFormSection list="true"}
			<label for="arkAssignmentMode">{translate key="plugins.pubIds.simplearkpubid.manager.settings.assignmentMode"}</label>
            {fbvElement type="select" id="arkAssignmentMode" from=$arkAssignmentModeOptions selected=$arkAssignmentMode translate=false}
            <p class="pkp_help">{translate key="plugins.pubIds.simplearkpubid.manager.settings.assignmentMode.apiHelp"}</p>
            <div id="simpleArkApiConnectFields" class="simplearkpubid_api_fields" style="margin-top:14px;" hidden>
                <label for="arkApiUrl">{translate key="plugins.pubIds.simplearkpubid.manager.settings.api.url"}</label>
                <input type="url" id="arkApiUrl" name="arkApiUrl" value="{$arkApiUrl|escape}" autocomplete="off" style="width:100%;max-width:48em" />
                <p class="pkp_help">{translate key="plugins.pubIds.simplearkpubid.manager.settings.api.urlHelp"}</p>
                <label for="arkApiToken">{translate key="plugins.pubIds.simplearkpubid.manager.settings.api.token"}</label>
                <textarea id="arkApiToken" rows="2" autocomplete="off" spellcheck="false" style="width:100%;max-width:48em;"></textarea>
                <p class="pkp_help">{translate key="plugins.pubIds.simplearkpubid.manager.settings.api.tokenHelp"}</p>
                <button type="button" class="pkp_button" id="simpleArkApiConnectButton"
                    data-url="{url router=PKP\core\PKPApplication::ROUTE_COMPONENT op="manage" category="pubIds" plugin=$pluginName verb="connectApi"}">
                    {translate key="plugins.pubIds.simplearkpubid.manager.settings.api.connect"}
                </button>
                <div id="simpleArkApiConnectionState" role="status" aria-live="polite" data-connected="{if $arkApiHasToken}1{else}0{/if}"
                    data-connected-label="{translate key="plugins.pubIds.simplearkpubid.manager.settings.api.connected"}"
                    data-inactive-label="{translate key="plugins.pubIds.simplearkpubid.manager.settings.api.inactive"}"
                    data-failed-label="{translate key="plugins.pubIds.simplearkpubid.manager.settings.api.connectionFailed"}"
                    data-invalid-url-label="{translate key="plugins.pubIds.simplearkpubid.manager.settings.api.invalidUrl"}"></div>
            </div>
			<p class="pkp_help">{translate key="plugins.pubIds.simplearkpubid.manager.settings.assignmentMode.description"}</p>
			{fbvElement type="checkbox" id="enablePublicationArk" label="plugins.pubIds.simplearkpubid.manager.settings.enablePublicationArk" checked=$enablePublicationArk|compare:true}
			{fbvElement type="checkbox" id="enableIssueArk" label="plugins.pubIds.simplearkpubid.manager.settings.enableIssueArk" checked=$enableIssueArk|compare:true}
			{fbvElement type="checkbox" id="displayInIssueToc" label="plugins.pubIds.simplearkpubid.manager.settings.displayInIssueToc" checked=$displayInIssueToc|compare:true}
			{fbvElement type="checkbox" id="preferArkInIssueToc" label="plugins.pubIds.simplearkpubid.manager.settings.preferArkInIssueToc" checked=$preferArkInIssueToc|compare:true}
			<p class="pkp_help">{translate key="plugins.pubIds.simplearkpubid.manager.settings.preferArkInIssueToc.description"}</p>
			{fbvElement type="checkbox" id="preferArkInArticlePage" label="plugins.pubIds.simplearkpubid.manager.settings.preferArkInArticlePage" checked=$preferArkInArticlePage|compare:true}
			<p class="pkp_help">{translate key="plugins.pubIds.simplearkpubid.manager.settings.preferArkInArticlePage.description"}</p>
			{fbvElement type="checkbox" id="citeWithArk" label="plugins.pubIds.simplearkpubid.citation.prefer" checked=$citeWithArk|compare:true}
			{fbvElement type="checkbox" id="citeWithArkAndDoi" label="plugins.pubIds.simplearkpubid.citation.both" checked=$citeWithArkAndDoi|compare:true}
			{fbvElement type="checkbox" id="showPublicArkHelp" label="plugins.pubIds.simplearkpubid.publicHelp.setting" checked=$showPublicArkHelp|compare:true}
			<p class="pkp_help">{translate key="plugins.pubIds.simplearkpubid.publicHelp.settingDescription"}</p>
			<p class="pkp_help">{translate key="plugins.pubIds.simplearkpubid.citation.help"}</p>
{/fbvFormSection}
	{/fbvFormArea}

	{fbvFormArea id="arkResolverFormArea" title="plugins.pubIds.simplearkpubid.manager.settings.arkResolver"}
		{fbvFormSection}
			<p class="pkp_help">{translate key="plugins.pubIds.simplearkpubid.manager.settings.arkResolver.description"}</p>
			{fbvElement type="text" id="arkResolver" value=$arkResolver label="plugins.pubIds.simplearkpubid.manager.settings.arkResolver" maxlength="255" size=$fbvStyles.size.MEDIUM}
		{/fbvFormSection}
	{/fbvFormArea}

	{fbvFormArea id="arkPrefixFormArea" title="plugins.pubIds.simplearkpubid.manager.settings.arkPrefix"}
		{fbvFormSection}
			<p class="pkp_help">{translate key="plugins.pubIds.simplearkpubid.manager.settings.arkPrefix.description"}</p>
			<p class="pkp_help">{translate key="plugins.pubIds.simplearkpubid.manager.settings.arkPrefix.caicyt"}</p>
			{fbvElement type="text" id="arkPrefix" value=$arkPrefix required="true" label="plugins.pubIds.simplearkpubid.manager.settings.arkPrefix" maxlength="40" size=$fbvStyles.size.MEDIUM}
		{/fbvFormSection}
	{/fbvFormArea}


	{fbvFormArea id="arkMintFormArea" title="plugins.pubIds.simplearkpubid.manager.settings.mintTitle"}
		{fbvFormSection}
			<p class="pkp_help">{translate key="plugins.pubIds.simplearkpubid.manager.settings.mintDescription"}</p>
			{capture assign=mintStyleLabel}{translate key="plugins.pubIds.simplearkpubid.manager.settings.mintStyle"}{/capture}
			{fbvElement type="select" id="arkMintStyle" from=$arkMintStyleOptions selected=$arkMintStyle label=$mintStyleLabel translate=false}
		{/fbvFormSection}
		{fbvFormSection}
			<p class="pkp_help">{translate key="plugins.pubIds.simplearkpubid.manager.settings.countersDescription"}</p>
			{fbvElement type="text" id="arkAlphaCounter" value=$arkAlphaCounter label="plugins.pubIds.simplearkpubid.manager.settings.alphaCounter" maxlength="20" size=$fbvStyles.size.SMALL}
			{fbvElement type="text" id="arkNumCounter" value=$arkNumCounter label="plugins.pubIds.simplearkpubid.manager.settings.numCounter" maxlength="20" size=$fbvStyles.size.SMALL}
		{/fbvFormSection}
	{/fbvFormArea}


	{fbvFormArea id="arkLocalResolverFormArea" title="plugins.pubIds.simplearkpubid.manager.settings.localResolver"}
		{fbvFormSection}
			<p class="pkp_help">{translate key="plugins.pubIds.simplearkpubid.manager.settings.localResolver.description"}</p>
			<input type="text" value="{$localResolverUrl|escape}" readonly="readonly" style="width:100%; max-width:48em;" />
			<p class="pkp_help">{translate key="plugins.pubIds.simplearkpubid.manager.settings.localResolver.trailingSlash"}</p>
			<p class="pkp_help">{translate key="plugins.pubIds.simplearkpubid.manager.settings.localResolver.webApp"}</p>
			<p><a href="{$localResolverStatusUrl|escape}" target="_blank" rel="noopener">{translate key="plugins.pubIds.simplearkpubid.resolver.serviceStatus"}</a></p>
		{/fbvFormSection}
	{/fbvFormArea}

	{fbvFormArea id="arkResolverCreditFormArea" title="plugins.pubIds.simplearkpubid.manager.settings.resolverCredit.title"}
		{fbvFormSection list="true"}
			{fbvElement type="checkbox" id="showResolverCredit" label="plugins.pubIds.simplearkpubid.manager.settings.resolverCredit.question" checked=$showResolverCredit|compare:true}
			<p class="pkp_help">{translate key="plugins.pubIds.simplearkpubid.manager.settings.resolverCredit.description"}</p>
			<div class="simplearkpubid_credit_preview" aria-label="{translate key="plugins.pubIds.simplearkpubid.manager.settings.resolverCredit.previewLabel"}">
				<div>{translate key="plugins.pubIds.simplearkpubid.resolver.credit.line1"}</div>
				<div>{translate key="plugins.pubIds.simplearkpubid.resolver.credit.line2"}</div>
			</div>
			<p class="pkp_help">{translate key="plugins.pubIds.simplearkpubid.manager.settings.resolverCredit.scope"}</p>
		{/fbvFormSection}
	{/fbvFormArea}

    </section>
    <section id="simpleArkShouldersPanel" role="tabpanel" aria-labelledby="simpleArkTabShoulders" hidden>
	{fbvFormArea id="arkIssueShoulderArea" title="plugins.pubIds.simplearkpubid.manager.settings.issueShoulder"}
		{fbvFormSection}
			<p class="pkp_help">{translate key="plugins.pubIds.simplearkpubid.manager.settings.issueShoulder.description"}</p>
			{fbvElement type="text" id="issueShoulder" value=$issueShoulder label="plugins.pubIds.simplearkpubid.manager.settings.issueShoulder" maxlength="3" size=$fbvStyles.size.SMALL}
		{/fbvFormSection}
	{/fbvFormArea}
    {fbvFormArea id="arkSectionShoulderArea" title="plugins.pubIds.simplearkpubid.manager.settings.sectionShoulders"}
        {fbvFormSection}
            <p class="pkp_help">{translate key="plugins.pubIds.simplearkpubid.manager.settings.sectionShoulders.description"}</p>
            <p class="pkp_help">{translate key="plugins.pubIds.simplearkpubid.manager.settings.shoulder.pattern"}</p>
            <input type="hidden" name="sectionShouldersPresent" value="1" />
            {foreach from=$shoulderRows item=section}
                <div style="margin: .75em 0;">
                    <label for="simpleArkShoulder{$section.id|escape}">{$section.title|escape}</label>
                    <input type="text" class="pkp_form_text" id="simpleArkShoulder{$section.id|escape}" name="sectionShoulders[{$section.id|escape}]" value="{$section.shoulder|escape}" maxlength="3" size="5" autocomplete="off" spellcheck="false" />
                </div>
            {foreachelse}
                <p>{translate key="plugins.pubIds.simplearkpubid.manager.settings.sectionShoulders.empty"}</p>
            {/foreach}
        {/fbvFormSection}
    {/fbvFormArea}
    </section>
    {fbvFormButtons submitText="common.save"}
</form>

	<section id="simpleArkAdvancedPanel" role="tabpanel" aria-labelledby="simpleArkTabAdvanced" hidden>
{* Export bindings as a clean TSV (no HTML). Open in a new tab/window so the browser triggers a download. *}
<h3>{translate key="plugins.pubIds.simplearkpubid.manager.settings.export.title"}</h3>
<p>{translate key="plugins.pubIds.simplearkpubid.manager.settings.export.description"}</p>
<div>
	<a class="pkp_button" href="{url router=PKP\core\PKPApplication::ROUTE_COMPONENT op="manage" category="pubIds" plugin=$pluginName verb="exportBindings"}" target="_blank" rel="noopener">
		{translate key="plugins.pubIds.simplearkpubid.manager.settings.downloadBindingsSimpleArk"}
	</a>
</div>

<form id="simpleArkBulkActionsForm" class="simplearkpubid_bulk_actions" method="post" action="#"
	data-working="{translate key="plugins.pubIds.simplearkpubid.manager.settings.bulk.working"}"
	data-request-failed="{translate key="plugins.pubIds.simplearkpubid.manager.settings.bulk.requestFailed"}">
	{csrf}
	<h3>{translate key="plugins.pubIds.simplearkpubid.manager.settings.bulk.title"}</h3>
	<p>{translate key="plugins.pubIds.simplearkpubid.manager.settings.bulk.description"}</p>
	<p class="pkp_help">{translate key="plugins.pubIds.simplearkpubid.manager.settings.bulk.savedSettings"}</p>

	<div class="simplearkpubid_bulk_buttons">
		<button type="button" class="pkp_button" data-simpleark-bulk-action="bulkAssign"
			data-url="{url router=PKP\core\PKPApplication::ROUTE_COMPONENT op="manage" category="pubIds" plugin=$pluginName verb="bulkAssign"}">
			{translate key="plugins.pubIds.simplearkpubid.manager.settings.bulk.assign"}
		</button>
		<button type="button" class="pkp_button simplearkpubid_bulk_warning" data-simpleark-bulk-action="bulkReassign"
			data-url="{url router=PKP\core\PKPApplication::ROUTE_COMPONENT op="manage" category="pubIds" plugin=$pluginName verb="bulkReassign"}"
			data-confirm-title="{translate key="plugins.pubIds.simplearkpubid.manager.settings.bulk.reassign.confirmTitle"}"
			data-confirm-message="{translate key="plugins.pubIds.simplearkpubid.manager.settings.bulk.reassign.confirmMessage"}">
			{translate key="plugins.pubIds.simplearkpubid.manager.settings.bulk.reassign"}
		</button>
		<button type="button" class="pkp_button simplearkpubid_bulk_danger" data-simpleark-bulk-action="bulkDelete"
			data-url="{url router=PKP\core\PKPApplication::ROUTE_COMPONENT op="manage" category="pubIds" plugin=$pluginName verb="bulkDelete"}"
			data-confirm-title="{translate key="plugins.pubIds.simplearkpubid.manager.settings.bulk.delete.confirmTitle"}"
			data-confirm-message="{translate key="plugins.pubIds.simplearkpubid.manager.settings.bulk.delete.confirmMessage"}">
			{translate key="plugins.pubIds.simplearkpubid.manager.settings.bulk.delete"}
		</button>
	</div>

	<div class="simplearkpubid_bulk_status" role="status" aria-live="polite" hidden></div>

	<div class="simplearkpubid_confirm_overlay" hidden>
		<div class="simplearkpubid_confirm_dialog" role="dialog" aria-modal="true" aria-labelledby="simpleArkConfirmTitle" aria-describedby="simpleArkConfirmMessage">
			<h4 id="simpleArkConfirmTitle"></h4>
			<p id="simpleArkConfirmMessage"></p>
			<div class="simplearkpubid_confirm_buttons">
				<button type="button" class="pkp_button" data-simpleark-confirm-cancel>{translate key="common.cancel"}</button>
				<button type="button" class="pkp_button simplearkpubid_bulk_danger" data-simpleark-confirm-accept></button>
			</div>
		</div>
	</div>
</form>


<div class="simplearkpubid_api_fields" id="simpleArkJatsConnection" style="margin-top:22px;">
    <h3>{translate key="plugins.pubIds.simplearkpubid.manager.settings.jats.title"}</h3>
    <p>{translate key="plugins.pubIds.simplearkpubid.manager.settings.jats.description"}</p>
    <label for="simpleArkJatsEndpoint">{translate key="plugins.pubIds.simplearkpubid.manager.settings.jats.url"}</label>
    <input id="simpleArkJatsEndpoint" type="text" readonly value="{$jatsApiUrl|escape}" style="width:100%;max-width:48em" onclick="this.select()" />
    <p class="pkp_help">{translate key="plugins.pubIds.simplearkpubid.manager.settings.jats.localeWarning"}</p>
    <p id="simpleArkJatsTokenState" data-active-label="{translate key="plugins.pubIds.simplearkpubid.manager.settings.jats.active"}" data-inactive-label="{translate key="plugins.pubIds.simplearkpubid.manager.settings.jats.inactive"}">{if $jatsHasToken}{translate key="plugins.pubIds.simplearkpubid.manager.settings.jats.active"}{else}{translate key="plugins.pubIds.simplearkpubid.manager.settings.jats.inactive"}{/if}</p>
    <form id="simpleArkJatsTokenForm" method="post" action="#">
      {csrf}
      <button type="button" class="pkp_button" id="simpleArkJatsTokenButton"
         data-url="{url router=PKP\core\PKPApplication::ROUTE_COMPONENT op="manage" category="pubIds" plugin=$pluginName verb="rotateJatsToken"}">
         {translate key="plugins.pubIds.simplearkpubid.manager.settings.jats.create"}
      </button>
      <button type="button" class="pkp_button" id="simpleArkJatsRevokeButton"
         data-url="{url router=PKP\core\PKPApplication::ROUTE_COMPONENT op="manage" category="pubIds" plugin=$pluginName verb="revokeJatsToken"}">
         {translate key="plugins.pubIds.simplearkpubid.manager.settings.jats.revoke"}
      </button>
      <p class="pkp_help">{translate key="plugins.pubIds.simplearkpubid.manager.settings.jats.warning"}</p>
      <div id="simpleArkJatsTokenResult" role="status" aria-live="polite"></div>
    </form>
</div>
	</section>
</div>
<p><span class="formRequired">{translate key="common.requiredField"}</span></p>
