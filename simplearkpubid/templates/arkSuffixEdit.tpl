{* Copyright (c) 2026 Ismael Cáceres-Correa. GPL-2.0-only. *}
{assign var=pubObjectType value=$pubIdPlugin->getPubObjectType($pubObject)}
{if $pubIdPlugin->isObjectTypeEnabled($pubObjectType,$currentContext->getId())}
    {assign var=storedPubId value=$pubIdPlugin->getStoredPubIdNormalized($pubObject)}
    {assign var=assignmentMode value=$pubIdPlugin->getSetting($currentContext->getId(),'arkAssignmentMode')}
    {assign var=publishedArkObject value=$pubIdPlugin->isPublishedArkObject($pubObject)}
    {fbvFormArea id="pubIdARKFormArea" class="border" title="plugins.pubIds.simplearkpubid.editor.ark"}
        {if $storedPubId}
            {fbvFormSection}<p><strong>{$storedPubId|escape}</strong></p>{/fbvFormSection}
        {/if}
        {if !$formDisabled && (!$publishedArkObject || !$storedPubId)}
            {if $assignmentMode == 'manual'}
                {fbvFormSection}
                    {fbvElement type="text" id="manualObjectArk" value=$storedPubId label="plugins.pubIds.simplearkpubid.editor.ark"}
                    <p class="pkp_help">{translate key="plugins.pubIds.simplearkpubid.editor.manualArkHint"}</p>
                {/fbvFormSection}
            {else}
                {fbvFormSection list=true}
                    {if $storedPubId}
                        {fbvElement type="checkbox" id="assignArk" value="1" label="plugins.pubIds.simplearkpubid.editor.reassignArk"}
                    {else}
                        {fbvElement type="checkbox" id="assignArk" value="1" label="plugins.pubIds.simplearkpubid.editor.assignArk"}
                    {/if}
                {/fbvFormSection}
            {/if}
            {if $storedPubId && !$publishedArkObject}
                {fbvFormSection list=true}
                    {fbvElement type="checkbox" id="clearArk" value="1" label="plugins.pubIds.simplearkpubid.editor.clearArk"}
                {/fbvFormSection}
            {/if}
        {/if}
        {if $pubObjectType == 'Issue'}
            {assign var=effectiveShoulder value=$pubIdPlugin->getEffectiveIssueShoulderForUi($currentContext->getId(),$pubObject)}
            {fbvFormSection}
                {if $effectiveShoulder}<p class="pkp_help">{translate key="plugins.pubIds.simplearkpubid.editor.issueEffectiveShoulder" shoulder=$effectiveShoulder}</p>{else}<p class="pkp_help">{translate key="plugins.pubIds.simplearkpubid.editor.issueEffectiveShoulderNone"}</p>{/if}
            {/fbvFormSection}
        {/if}
    {/fbvFormArea}
{/if}
