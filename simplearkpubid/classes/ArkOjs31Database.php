<?php
/** Copyright (c) 2026 Ismael Cáceres-Correa. Affiliation: Realidad e Historia. GPL-2.0-only. */
/** OJS 3.1 uses ADOdb for native DAOs and bundles Illuminate.
 * Keep the plugin connection stable without changing PKP's global manager.
 * All plugin-managed transactional writes use this same connection.
 */
final class ArkOjs31Database {
    private static $manager;
    public static function connection() {
        if (!self::$manager) {
            $driver = strpos(strtolower((string)Config::getVar('database','driver')), 'postgres') === 0 ? 'pgsql' : 'mysql';
            $charset = Config::getVar('i18n','connection_charset') === 'latin1' ? 'latin1' : 'utf8';
            $manager = new \Illuminate\Database\Capsule\Manager();
            $manager->addConnection([
                'driver'=>$driver, 'host'=>Config::getVar('database','host'),
                'database'=>Config::getVar('database','name'), 'username'=>Config::getVar('database','username'),
                'password'=>Config::getVar('database','password'), 'port'=>Config::getVar('database','port'),
                'unix_socket'=>Config::getVar('database','unix_socket'), 'charset'=>$charset,
                'collation'=>Config::getVar('database','collation','utf8_general_ci'),
            ]);
            $manager->setFetchMode(PDO::FETCH_OBJ);
            self::$manager = $manager;
        }
        return self::$manager->getConnection();
    }
    public static function table($table) { return self::connection()->table($table); }
    public static function query() { return self::connection()->query(); }
    public static function raw($value) { return self::connection()->raw($value); }
    public static function select($sql, $bindings = []) { return self::connection()->select($sql,$bindings); }
    public static function transaction($callback, $attempts = 1) {
        // Native DAOs use ADOdb, not this PDO; their cache is invalidated only
        // after the plugin transaction has ended (including on rollback).
        try { return self::connection()->transaction($callback,$attempts); }
        finally { self::flushCaches(); }
    }
    public static function flushCaches() {
        if (self::connection()->transactionLevel() !== 0) return;
        if (class_exists('DAORegistry')) {
            DAORegistry::getDAO('IssueDAO')->flushCache();
            Application::getSubmissionDAO()->flushCache();
        }
    }
}
