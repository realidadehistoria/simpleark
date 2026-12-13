<?php
/** Copyright (c) 2026 Ismael Cáceres-Correa. Affiliation: Realidad e Historia. GPL-2.0-only. */
if (!class_exists('PluginRegistry', false)) return;
import('lib.pkp.classes.plugins.Plugin');

/** OJS 3.1 dispatcher loads generic plugins before its page router calls LoadHandler.
 * This non-lazy adapter only loads the actual enabled PubIdPlugin and delegates.
 * No second identifier plugin, settings, routes, API or data store are defined here.
 */
class SimpleArkRouteBridgePlugin extends Plugin {
    public function getName() { return 'simplearkroutebridgeplugin'; }
    public function getDisplayName() { return 'Simple ARK (PubID) — OJS 3.1 routing bridge'; }
    public function getDescription() { return 'Internal early-routing adapter for the native Simple ARK public identifier plugin.'; }
    public function getHideManagement() { return true; }
    public function isSitePlugin() { return true; }

    public function register($category, $path, $mainContextId = null) {
        if ($category !== 'generic' || $path !== 'plugins/generic/simplearkroutebridge') return false;
        if (PluginRegistry::getPlugin('generic', $this->getName())) return false;
        if (!parent::register($category, $path, $mainContextId)) return false;
        if (Config::getVar('general', 'installed') && !defined('RUNNING_UPGRADE')) {
            HookRegistry::register('LoadHandler', [$this, 'loadNativePubId'], HOOK_SEQUENCE_CORE);
        }
        return true;
    }

    public function loadNativePubId($hookName, $args) {
        $request = Application::getRequest();
        $router = $request ? $request->getRouter() : null;
        if (!$router || !is_a($router, 'PKPPageRouter')) return false;
        $context = $request->getContext();
        if (!$context || !$context->getEnabled()) return false;
        $cid = (int)$context->getId();
        if ($cid <= 0) return false;
        $plugin = PluginRegistry::getPlugin('pubIds', 'simplearkpubidplugin');
        if (!$plugin) {
            // Respect the native version/enabled-product registry. Never enable PubID here.
            $products = Application::getApplication()->getEnabledProducts('plugins.pubIds', $cid);
            if (!isset($products['simplearkpubid'])) return false;
            if (!is_file('plugins/pubIds/simplearkpubid/index.php')) return false;
            PluginRegistry::loadPlugin('pubIds', 'simplearkpubid', $cid);
            $plugin = PluginRegistry::getPlugin('pubIds', 'simplearkpubidplugin');
        }
        if (!$plugin || !is_a($plugin, 'SimpleArkPubIdPlugin') || !$plugin->getEnabled($cid)) return false;
        // HookRegistry::call may be iterating a snapshot of its callbacks. The hook
        // just registered by PubID may not run in THIS dispatch: delegate explicitly.
        return $plugin->setLocalResolverHandler($hookName, $args);
    }
}
