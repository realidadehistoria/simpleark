{**
 * @file plugins/pubIds/simplearkpubid/templates/arkSuffixEdit.tpl
 *
 * Display ARK block in the legacy Public Identifiers form.
 *
 * For Issues: compact controls (Assign / Clear / Reassign) to match the
 * Publication Identifiers experience. Actions are applied when the issue is saved.
 *
 * IMPORTANT: Do not advance internal counters in this template.
 *}

{assign var=pubObjectType value=$pubIdPlugin->getPubObjectType($pubObject)}
{assign var=enableObjectArk value=$pubIdPlugin->getSetting($currentContext->getId(), "enable`$pubObjectType`Ark")}
{if $enableObjectArk}
	{assign var=storedPubId value=$pubIdPlugin->getStoredPubIdNormalized($pubObject)}
	{fbvFormArea id="pubIdARKFormArea" class="border" title="plugins.pubIds.simplearkpubid.editor.ark"}

        {* Chapter identifiers are edited in OMP's chapter form. *}
        {if $pubObjectType == 'Chapter'}
            {assign var=assignmentMode value=$pubIdPlugin->getSetting($currentContext->getId(), "arkAssignmentMode")}
            {if $assignmentMode == 'manual'}
                {fbvFormSection}
                    {fbvElement type="text" label="plugins.pubIds.simplearkpubid.editor.ark" id="arkSuffix" value=$storedPubId size=$fbvStyles.size.MEDIUM inline=true disabled=$formDisabled}
                    <input type="hidden" name="assignArk" value="1" />
                    <p class="pkp_help">{translate key="plugins.pubIds.simplearkpubid.editor.manualArkHint"}</p>
                {/fbvFormSection}
            {elseif $storedPubId}
                {fbvFormSection}
                    <p><span class="simplearkpubid_idlogo simplearkpubid_idlogo--ark" aria-hidden="true"></span><strong>{$storedPubId|escape}</strong></p>
                    <p class="pkp_help">{translate key="plugins.pubIds.simplearkpubid.editor.chapterAssigned"}</p>
                    {if !$formDisabled && isset($clearPubIdLinkActionArk) && $clearPubIdLinkActionArk}
                        {include file="linkAction/linkAction.tpl" action=$clearPubIdLinkActionArk contextId="publicIdentifiersForm"}
                    {/if}
                {/fbvFormSection}
            {else}
                {fbvFormSection}
                    {if !$formDisabled && $canBeAssigned}
                        <input type="hidden" name="assignArk" id="simplearkpubid_assign_chapter_ark" value="0" />
                        <button type="submit" class="pkp_button" onclick="document.getElementById('simplearkpubid_assign_chapter_ark').value='1';">{translate key="plugins.pubIds.simplearkpubid.editor.assignArk"}</button>
                        <p class="pkp_help">{translate key="plugins.pubIds.simplearkpubid.editor.chapterSaveHint"}</p>
                    {else}
                        <p class="pkp_help">{translate key="plugins.pubIds.simplearkpubid.editor.missingParts"}</p>
                    {/if}
                {/fbvFormSection}
            {/if}
        {* Keep the existing generic Public Identifiers UI for other object types. *}
        {elseif $pubObjectType == 'Issue'}
			{assign var=assignmentMode value=$pubIdPlugin->getSetting($currentContext->getId(), "arkAssignmentMode")}
			{assign var=effectiveShoulder value=$pubIdPlugin->getEffectiveIssueShoulderForUi($currentContext->getId(), $pubObject)}
			{assign var=canChangeIssueArk value=true}
			{if $pubObject->getPublished() && $storedPubId}
				{assign var=canChangeIssueArk value=false}
			{/if}

			{if $assignmentMode == 'manual'}
				{fbvFormSection}
					{capture assign=arkFieldLabel}{translate key="plugins.pubIds.simplearkpubid.editor.ark"}{/capture}
					<input type="text" name="manualIssueArk" id="simplearkpubid_manual_issue_ark" value="{$storedPubId|escape}" aria-label="{$arkFieldLabel|escape}" class="pkp_form_text" {if $formDisabled || !$canChangeIssueArk}disabled="disabled"{/if} />
					<p class="pkp_help">{translate key="plugins.pubIds.simplearkpubid.editor.manualArkHint"}</p>
					{if !$formDisabled && $canChangeIssueArk}
						<p class="pkp_help">{translate key="plugins.pubIds.simplearkpubid.editor.manualIssueSaveHint"}</p>
						{if $storedPubId && !$pubObject->getPublished() && isset($clearPubIdLinkActionArk) && $clearPubIdLinkActionArk}
							{include file="linkAction/linkAction.tpl" action=$clearPubIdLinkActionArk contextId="publicIdentifiersForm"}
						{/if}
					{/if}
				{/fbvFormSection}
			{else}
				{if $storedPubId}
					{fbvFormSection}
						<p><span class="simplearkpubid_idlogo simplearkpubid_idlogo--ark" aria-hidden="true"></span><strong>{$storedPubId|escape}</strong></p>
						<p class="pkp_help">{translate key="plugins.pubIds.simplearkpubid.editor.issueAssigned"}</p>
						{if !$formDisabled && !$pubObject->getPublished() && isset($clearPubIdLinkActionArk) && $clearPubIdLinkActionArk}
							{include file="linkAction/linkAction.tpl" action=$clearPubIdLinkActionArk contextId="publicIdentifiersForm"}
						{/if}
					{/fbvFormSection}
				{/if}

				{if !$formDisabled && $canChangeIssueArk}
					{if $storedPubId}
						{capture assign=mintButtonLabel}{translate key="plugins.pubIds.simplearkpubid.editor.reassignArk"}{/capture}
					{else}
						{capture assign=mintButtonLabel}{translate key="plugins.pubIds.simplearkpubid.editor.assignArk"}{/capture}
					{/if}
					{fbvFormSection}
						<input type="hidden" name="assignArk" id="simplearkpubid_assign_issue_ark" value="0" />
						<button type="submit" class="pkp_button" onclick="document.getElementById('simplearkpubid_assign_issue_ark').value='1';">{$mintButtonLabel|escape}</button>
						{if $storedPubId}
							<p class="pkp_help">{translate key="plugins.pubIds.simplearkpubid.editor.issueReassignHint"}</p>
						{else}
							<p class="pkp_help">{translate key="plugins.pubIds.simplearkpubid.editor.issueSaveHint"}</p>
						{/if}
					{/fbvFormSection}
				{/if}
			{/if}

			{fbvFormSection}
				{if $effectiveShoulder}
					<p class="pkp_help">{translate key="plugins.pubIds.simplearkpubid.editor.issueEffectiveShoulder" shoulder=$effectiveShoulder}</p>
				{else}
					<p class="pkp_help">{translate key="plugins.pubIds.simplearkpubid.editor.issueEffectiveShoulderNone"}</p>
				{/if}
			{/fbvFormSection}

		{else}
			{* Default behaviour for other objects (minimal / checkbox-based) *}
			{assign var=assignmentMode value=$pubIdPlugin->getSetting($currentContext->getId(), "arkAssignmentMode")}
			{if $assignmentMode == 'manual' && $pubObjectType == 'Chapter'}
				{fbvFormSection}
					{fbvElement type="text" label="plugins.pubIds.simplearkpubid.editor.ark" id="arkSuffix" value=$storedPubId size=$fbvStyles.size.MEDIUM inline=true disabled=$formDisabled}
					<input type="hidden" name="assignArk" value="1">
					<p class="pkp_help">{translate key="plugins.pubIds.simplearkpubid.editor.manualArkHint"}</p>
				{/fbvFormSection}
			{elseif $storedPubId}
				{fbvFormSection}
					<p><span class="simplearkpubid_idlogo simplearkpubid_idlogo--ark" aria-hidden="true"></span><strong>{$storedPubId|escape}</strong></p>
				{/fbvFormSection}
			{else}
				{assign var=pubId value=$pubIdPlugin->getPubId($pubObject)}
				{if !$formDisabled}
					{fbvFormSection}
						{if $pubId}
							<p class="pkp_help"><span class="simplearkpubid_idlogo simplearkpubid_idlogo--ark" aria-hidden="true"></span><strong>{$pubId|escape}</strong></p>
						{/if}
						{if $canBeAssigned}
							{assign var=templatePath value=$pubIdPlugin->getTemplateResource('arkAssignCheckBox.tpl')}
							{include file=$templatePath pubId=$pubId pubObjectType=$pubObjectType disabled=$formDisabled}
						{else}
							<p class="pkp_help">{translate key="plugins.pubIds.simplearkpubid.editor.missingParts"}</p>
						{/if}
					{/fbvFormSection}
				{else}
					<p class="pkp_help">{translate key="plugins.pubIds.simplearkpubid.editor.missingParts"}</p>
				{/if}
			{/if}
		{/if}
	{/fbvFormArea}
{/if}
