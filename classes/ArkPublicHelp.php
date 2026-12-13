<?php
/** Copyright (c) 2026 Ismael Cáceres-Correa. Affiliation: Realidad e Historia. AGPL-3.0-only. */
final class ArkPublicHelp
{
    private $plugin;
    public function __construct($plugin) { $this->plugin = $plugin; }

    /** Append only on a public sidebar in an explicitly opted-in context. */
    public function display($hookName, $args): bool
    {
        $request = Application::get()->getRequest();
        $context = $request ? $request->getContext() : null;
        $cid = $context ? (int) $context->getId() : 0;
        if (!$cid || !$this->plugin->getEnabled($cid) || !$this->plugin->getSetting($cid, 'showPublicArkHelp')) return false;
        if (!array_key_exists(2, $args) || ArkPhp74::contains((string)$args[2], 'simpleark-public-help')) return false;
        $template = TemplateManager::getManager($request);
        if (!$template) return false;
        $base = rtrim($request->getBaseUrl(), '/') . '/' . trim($this->plugin->getPluginPath(), '/');
        try {
            $template->assign('simpleArkHelpLogo', $base . '/assets/logo.svg');
            $template->assign('simpleArkHelpCss', $base . '/styles/publicHelpBlock.css?v=1.0.0.3-modal');
            $template->assign('simpleArkHelpJs', $base . '/js/publicHelpBlock.js?v=1.0.0.3-modal');
            $args[2] = (string)$args[2] . $template->fetch($this->plugin->getTemplateResource('publicHelpBlock.tpl'));
        } catch (\Throwable $e) {
            error_log('[Simple ARK (PubID)] Public help: ' . $e->getMessage());
        }
        return false;
    }
}
