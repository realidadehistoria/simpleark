<?php
/** Copyright (c) 2026 Ismael Cáceres-Correa. GPL-2.0-only. */
if (!class_exists('PluginRegistry', false) || basename(dirname(__DIR__)) !== 'generic' || basename(__DIR__) !== 'simplearkroutebridge') return null;
require_once __DIR__.'/SimpleArkRouteBridgePlugin.inc.php';
$registered = PluginRegistry::getPlugin('generic', 'simplearkroutebridgeplugin');
return $registered instanceof SimpleArkRouteBridgePlugin ? $registered : new SimpleArkRouteBridgePlugin();
