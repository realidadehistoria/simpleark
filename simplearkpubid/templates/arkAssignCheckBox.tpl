{**
 * @file plugins/pubIds/simplearkpubid/templates/arkAssignCheckBox.tpl
 *
 * Displayed only if the ARK can be assigned.
 * Used by arkAssign.tpl and arkSuffixEdit.tpl.
 *}

{fbvFormSection list=true}
	{* Controlled minting: do not auto-check by default *}
	{fbvElement type="checkbox" id="assignArk" checked="false" value="1" label="plugins.pubIds.simplearkpubid.editor.assignArk" disabled=$disabled}
{/fbvFormSection}
