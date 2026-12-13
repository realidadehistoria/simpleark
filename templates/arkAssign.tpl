{**
 * @file plugins/pubIds/simplearkpubid/templates/arkAssign.tpl
 *
 * Wrapper for legacy forms that expect an assign template.
 * Reuse the main legacy UI (arkSuffixEdit.tpl).
 *}

{assign var=templatePath value=$pubIdPlugin->getTemplateResource('arkSuffixEdit.tpl')}
{include file=$templatePath}
