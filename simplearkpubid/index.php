<?php
/** Native OJS 3.0 public identifier plugin entry point. */
if (basename(__DIR__) !== 'simplearkpubid' || basename(dirname(__DIR__)) !== 'pubIds') {
    return null;
}
$classFile = __DIR__ . '/SimpleArkPubIdPlugin.inc.php';
if (class_exists('SimpleArkPubIdPlugin', false)) {
    $loadedFile = (new ReflectionClass('SimpleArkPubIdPlugin'))->getFileName();
    if (realpath($loadedFile) !== realpath($classFile)) {
        error_log('Simple ARK (PubID) OJS 3.0: conflicting class; retain only plugins/pubIds/simplearkpubid.');
        return null;
    }
} else {
    require_once $classFile;
}
$registered = PluginRegistry::getPlugin('pubIds', 'simplearkpubidplugin');
return $registered instanceof SimpleArkPubIdPlugin ? $registered : new SimpleArkPubIdPlugin();
