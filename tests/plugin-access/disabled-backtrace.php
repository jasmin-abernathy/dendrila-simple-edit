<?php
/** Run with PHP 8+ and -d disable_functions=debug_backtrace. */
if (function_exists('debug_backtrace')) {
    fwrite(STDERR, "Run this test with debug_backtrace disabled.\n");
    exit(2);
}
define('ABSPATH', __DIR__ . '/');
function get_current_user_id() { return 7; }
final class Dendrila_Simple_Edit_Admin_Access {
    public static function is_restricted_user($user = null) { return true; }
    public static function selected_plugins() { throw new RuntimeException('Unexpected expansion of permissions'); }
}
require dirname(__DIR__, 2) . '/includes/class-dendrila-simple-edit-plugin-access.php';
if (Dendrila_Simple_Edit_Plugin_Access::origin_plugin() !== '' ||
    Dendrila_Simple_Edit_Plugin_Access::origin_plugin('register_post_type') !== '') {
    throw new RuntimeException('Caller ownership must remain unknown.');
}
$existing = array('read' => true);
$actual = Dendrila_Simple_Edit_Plugin_Access::filter_capabilities(
    $existing, array('manage_options'), array('manage_options', 7), (object) array('ID'=>7));
if ($existing !== $actual) { throw new RuntimeException('Permissions changed without provenance.'); }
echo "PASS: missing backtrace fails closed without a fatal error.\n";
