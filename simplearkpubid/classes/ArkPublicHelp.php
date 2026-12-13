<?php
/** Copyright (c) 2026 Ismael Cáceres-Correa. Affiliation: Realidad e Historia. GPL-2.0-only. */
final class ArkPublicHelp
{
    private $plugin;
    public function __construct($plugin) { $this->plugin = $plugin; }

    /** Append only on a public sidebar in an explicitly opted-in context. */
    public function display($hookName, $args) {
        $request = Application::getRequest();
        $context = $request ? $request->getContext() : null;
        $cid = $context ? (int) $context->getId() : 0;
        if (!$cid || !$this->plugin->getEnabled($cid) || !$this->plugin->getSetting($cid, 'showPublicArkHelp')) return false;
        // OJS 2 shares the sidebar hook with the manager and editorial pages.
        // Only attach the reader guide on known public reading/browsing routes.
        $router = $request->getRouter();
        if (!$router || !is_a($router, 'PKPPageRouter')) return false;
        $page = (string)$router->getRequestedPage($request);
        $op = (string)$router->getRequestedOp($request);
        $public = array(
            'index'=>array('','index'), 'article'=>array('view'),
            'issue'=>array('','index','current','archive','view'),
            'search'=>array('','index','search','authors','authorsIndex','titles'),
            'about'=>array('','index','editorialTeam','editorialPolicies','submissions','contact','history','siteMap'),
            'announcement'=>array('','index','view'), 'simpleark'=>array('resolve','status')
        );
        if (!isset($public[$page]) || !in_array($op, $public[$page], true)) return false;
        if (!array_key_exists(2, $args) || ArkPhp56::contains((string)$args[2], 'simpleark-public-help')) return false;
        $template = TemplateManager::getManager($request);
        if (!$template) return false;
        $base = rtrim($request->getBaseUrl(), '/') . '/' . trim($this->plugin->getPluginPath(), '/');
        try {
            $template->assign('simpleArkHelpLogo', $base . '/assets/logo.svg');
            $template->assign('simpleArkHelpCss', $base . '/styles/publicHelpBlock.css?v=1.0.0.0-modal');
            $template->assign('simpleArkHelpJs', $base . '/js/publicHelpBlock.js?v=1.0.0.0-modal');
            $args[2] = (string)$args[2] . $template->fetch($this->plugin->getTemplateResource('publicHelpBlock.tpl'));
        } catch (\Exception $e) {
            error_log('[Simple ARK (PubID)] Public help: ' . $e->getMessage());
        }
        return false;
    }
}
