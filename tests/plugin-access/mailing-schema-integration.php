<?php
/** Disposable WordPress only: reproduce a 767-byte InnoDB limit, verify real activation, upgrade and failure. */
$root = getenv('DSE_WP_ROOT');
if (getenv('DSE_SCHEMA_ALLOW_TEST') !== '1' || !$root || !is_file($root . '/wp-load.php')) {
    fwrite(STDERR, "Use a fresh disposable WordPress lab and DSE_SCHEMA_ALLOW_TEST=1.\n");
    exit(2);
}
define('WP_ADMIN', true);
$_SERVER['HTTP_HOST'] = '127.0.0.1:8098';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['PHP_SELF'] = '/wp-admin/plugins.php';
require $root . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
function schema_check($condition, $message) {
    if (!$condition) { throw new RuntimeException('FAIL: ' . $message); }
    echo "PASS: " . $message . PHP_EOL;
}
global $wpdb;
schema_check(WP_DEBUG === true, 'WP_DEBUG is enabled');
schema_check(in_array(wp_parse_url(get_option('siteurl'), PHP_URL_HOST), array('127.0.0.1','localhost','::1'), true), 'Disposable loopback WordPress');
schema_check(stripos($wpdb->get_var('SELECT VERSION()'), 'mariadb') !== false ||
    $wpdb->get_var('SELECT VERSION()'), 'SQL server connected');
$plugin = 'dendrila-simple-edit/dendrila-simple-edit.php';
schema_check(!is_plugin_active($plugin), 'Plugin not yet activated');
$prefix = $wpdb->prefix . 'dendrila_simple_edit_ml_';
schema_check(!$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($prefix . 'contacts'))),
    'Fresh database with no contact table');
$previous = $wpdb->suppress_errors(true);
try {
    schema_check($wpdb->query('SET SESSION innodb_strict_mode=ON') !== false, 'Strict InnoDB session');
    $probe = $wpdb->prefix . 'dse_index_probe';
    $result = $wpdb->query($wpdb->prepare('CREATE TABLE %i (email varchar(254) NOT NULL, UNIQUE KEY email (email)) ENGINE=InnoDB ROW_FORMAT=COMPACT DEFAULT CHARSET=utf8mb4', $probe));
    $error = $wpdb->last_error;
    if ($result !== false) { $wpdb->query($wpdb->prepare('DROP TABLE %i', $probe)); }
    schema_check($result === false && (stripos($error, '767') !== false || stripos($error, 'key') !== false || stripos($error, 'index column size') !== false), 'Old 254-character utf8mb4 index genuinely rejected under COMPACT');
} finally { $wpdb->suppress_errors($previous); }
$force_compact = static function($query) use ($prefix) {
    if (preg_match('/^CREATE TABLE\s+`?' . preg_quote($prefix, '/') . '[a-z_]+`?\s*\(/i', ltrim($query))) {
        return rtrim(rtrim($query), ';') . ' ENGINE=InnoDB ROW_FORMAT=COMPACT;';
    }
    return $query;
};
add_filter('query', $force_compact, 99);
$http = $mail = 0;
add_filter('pre_http_request', static function($response) use (&$http) { $http++; return new WP_Error('blocked_test'); }, 100);
add_filter('pre_wp_mail', static function($response) use (&$mail) { $mail++; return true; }, 100);
$warnings = array();
set_error_handler(static function($severity, $message, $file, $line) use (&$warnings) {
    if (error_reporting() & $severity) { $warnings[] = $message . ' at ' . basename($file) . ':' . $line; }
    return true;
});
ob_start();
try { $activated = activate_plugin($plugin); }
finally { $output = ob_get_clean(); restore_error_handler(); }
schema_check(!is_wp_error($activated), 'Native activation returned success');
schema_check($output === '', 'Activation emitted no output');
schema_check(!$warnings, 'Activation raised no PHP warnings/notices: ' . implode('; ', $warnings));
schema_check($mail === 0 && $http === 0, 'Activation attempted no outbound mail or HTTP');
schema_check(Dendrila_Simple_Edit_Mailing::ready(), 'Verified schema marker set');
$tables = array('lists','contacts','members','reinvites','campaigns','queue','suppressions');
foreach ($tables as $suffix) {
    $table = $prefix . $suffix;
    $info = $wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS LIKE %s', $wpdb->esc_like($table)));
    schema_check($info && strtolower($info->Row_format) === 'compact', $suffix . ' is a real COMPACT table');
}
$column = $wpdb->get_row($wpdb->prepare('SHOW FULL COLUMNS FROM %i LIKE %s', $prefix.'contacts', 'email'));
schema_check($column && $column->Type === 'varchar(254)' && $column->Collation === 'ascii_general_ci', '254-character ASCII email column');
$index = $wpdb->get_row($wpdb->prepare('SHOW INDEX FROM %i WHERE Key_name=%s', $prefix.'contacts', 'email'));
schema_check($index && (int)$index->Non_unique === 0 && $index->Sub_part === null, 'Full case-insensitive unique index, no prefix');
$long = str_repeat('a',64).'@'.str_repeat('b',63).'.'.str_repeat('c',63).'.'.str_repeat('d',56).'.test';
schema_check(strlen($long) === 254 && is_email($long), 'Valid 254-character test address');
$now = current_time('mysql', true);
schema_check($wpdb->insert($prefix.'contacts', array('email'=>$long, 'created_at'=>$now, 'status'=>'unsubscribed')) === 1,
    'Full-length address stored');
$cid = (int)$wpdb->insert_id;
schema_check(Dendrila_Simple_Edit_Suppressions::record($long, 'test migration'), 'Opt-out recorded');
$previous = $wpdb->suppress_errors(true);
try {
    schema_check($wpdb->insert($prefix.'contacts', array('email'=>strtoupper($long), 'created_at'=>$now)) === false,
        'Case-insensitive duplicate rejected');
} finally { $wpdb->suppress_errors($previous); }
// Recreate a recognized v5 contacts schema with a legacy prefix index on COMPACT.
// A normal v5 utf8mb4 full index uses DYNAMIC, and is tested separately below.
schema_check($wpdb->query($wpdb->prepare('ALTER TABLE %i DROP INDEX email, MODIFY email varchar(254) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL, ADD UNIQUE KEY email (email(191))', $prefix.'contacts')) !== false,
    'Legacy utf8mb4 prefix index constructed');
update_option(Dendrila_Simple_Edit_Mailing::DB_OPTION, '5', false);
schema_check(Dendrila_Simple_Edit_Mailing::install(), 'Upgrade legacy prefix index');
$index = $wpdb->get_row($wpdb->prepare('SHOW INDEX FROM %i WHERE Key_name=%s', $prefix.'contacts', 'email'));
schema_check($index && (int)$index->Non_unique === 0 && $index->Sub_part === null, 'Legacy prefix replaced with full unique index');
schema_check($wpdb->get_var($wpdb->prepare('SELECT email FROM %i WHERE id=%d', $prefix.'contacts', $cid)) === $long,
    'Upgrade kept complete address and existing ID');
schema_check(Dendrila_Simple_Edit_Suppressions::is_blocked($long), 'Historical opt-out preserved');
schema_check($wpdb->query($wpdb->prepare('ALTER TABLE %i ROW_FORMAT=DYNAMIC', $prefix.'contacts')) !== false, 'DYNAMIC test table');
schema_check($wpdb->query($wpdb->prepare('ALTER TABLE %i MODIFY email varchar(254) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL', $prefix.'contacts')) !== false, 'Original v5 full utf8mb4 index restored');
update_option(Dendrila_Simple_Edit_Mailing::DB_OPTION, '5', false);
schema_check(Dendrila_Simple_Edit_Mailing::install(), 'Upgrade original v5 full index');
schema_check($wpdb->get_var($wpdb->prepare('SELECT email FROM %i WHERE id=%d', $prefix.'contacts', $cid)) === $long,
    'Original v5 upgrade lossless');
// Refuse to convert incompatible stored data instead of silently damaging it.
schema_check($wpdb->query($wpdb->prepare('ALTER TABLE %i MODIFY email varchar(254) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL', $prefix.'contacts')) !== false, 'Legacy unicode column for failure case');
// wpdb caches column charsets per request; use an ASCII SQL literal here to
// model a non-ASCII address already stored by the previous version.
$invalid_hex = bin2hex('échec@example.test');
schema_check($wpdb->query($wpdb->prepare("INSERT INTO %i (email,created_at) VALUES (CONVERT(UNHEX(%s) USING utf8mb4),%s)", $prefix.'contacts', $invalid_hex, $now)) === 1, 'Inserted deliberately incompatible historical data');
$bad = (int)$wpdb->insert_id;
update_option(Dendrila_Simple_Edit_Mailing::DB_OPTION, '5', false);
schema_check(!Dendrila_Simple_Edit_Mailing::install() && !Dendrila_Simple_Edit_Mailing::ready() &&
    get_option(Dendrila_Simple_Edit_Mailing::DB_OPTION) === false, 'Unsafe conversion fails closed without ready marker');
schema_check(strtolower((string)$wpdb->get_var($wpdb->prepare('SELECT HEX(email) FROM %i WHERE id=%d', $prefix.'contacts', $bad))) === $invalid_hex, 'Unconvertible legacy data left intact');
schema_check($wpdb->delete($prefix.'contacts', array('id'=>$bad)) === 1, 'Remove synthetic incompatible row');
schema_check(Dendrila_Simple_Edit_Mailing::install(), 'Recovery after incompatible row resolved');
// Force a CREATE TABLE failure and check the version marker is never set.
// Only the disposable lab queue is dropped. Existing production data is untouched.
schema_check($wpdb->query($wpdb->prepare('DROP TABLE %i', $prefix.'queue')) !== false, 'Removed empty test queue');
$break_create = static function($query) use ($prefix) {
    return preg_match('/^CREATE TABLE\s+`?' . preg_quote($prefix.'queue','/') . '`?\s*\(/i', ltrim($query)) ?
        'CREATE TABLE ' . $prefix . 'queue (bad INVALID_SQL_TYPE)' : $query;
};
add_filter('query', $break_create, 98);
ob_start();
try { $failed = Dendrila_Simple_Edit_Mailing::install(); }
finally { $output = ob_get_clean(); remove_filter('query', $break_create, 98); }
schema_check(!$failed && $output === '' && !Dendrila_Simple_Edit_Mailing::ready() &&
    get_option(Dendrila_Simple_Edit_Mailing::DB_OPTION) === false, 'Real failed table creation: no output, no false readiness');
schema_check(Dendrila_Simple_Edit_Mailing::lists() === array(), 'Lists fail closed after incomplete install');
schema_check(Dendrila_Simple_Edit_Mailing::install(), 'Retry recreates missing table and restores readiness');
schema_check(Dendrila_Simple_Edit_Suppressions::is_blocked($long), 'Repair did not discard opt-outs');
remove_filter('query', $force_compact, 99);
schema_check(Dendrila_Simple_Edit_Mailing::install(), 'Idempotent repeated installation');
schema_check($mail === 0 && $http === 0, 'No outbound requests during all migration tests');
echo "PASS: schema integration complete\n";
