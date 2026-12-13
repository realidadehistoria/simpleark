<?php
namespace APP\plugins\pubIds\simplearkpubid\classes;

use APP\core\Application;
use APP\template\TemplateManager;

/** Copyright (c) 2026 Ismael Cáceres-Correa. Affiliation: Realidad e Historia. AGPL-3.0-only. */
final class ArkPublicHelp
{
    public function __construct(private $plugin) {}

    /** Append only on a public sidebar in an explicitly opted-in context. */
    public function display($hookName, $args): bool
    {
        $request = Application::get()->getRequest();
        $context = $request ? $request->getContext() : null;
        $cid = $context ? (int) $context->getId() : 0;
        if (!$cid || !$this->plugin->getEnabled($cid) || !$this->plugin->getSetting($cid, 'showPublicArkHelp')) return false;
        if (!array_key_exists(2, $args) || str_contains((string)$args[2], 'simpleark-public-help')) return false;
        $template = TemplateManager::getManager($request);
        if (!$template) return false;
        $base = rtrim($request->getBaseUrl(), '/') . '/' . trim($this->plugin->getPluginPath(), '/');
        try {
            $template->assign('simpleArkHelpLogo', $base . '/assets/logo.svg');
            $template->assign('simpleArkHelpCss', $base . '/styles/publicHelpBlock.css?v=1.1.0.0-modal');
            $template->assign('simpleArkHelpJs', $base . '/js/publicHelpBlock.js?v=1.1.0.0-modal');
            $args[2] = (string)$args[2] . $template->fetch($this->plugin->getTemplateResource('publicHelpBlock.tpl'));
        } catch (\Throwable $e) {
            error_log('[Simple ARK (PubID)] Public help: ' . $e->getMessage());
        }
        return false;
    }
}
