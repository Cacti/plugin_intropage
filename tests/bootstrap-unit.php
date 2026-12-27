<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
 | http://www.cacti.net/                                                   |
 +-------------------------------------------------------------------------+
*/

/*
 * Test bootstrap.
 *
 * intropage's sources expect to be included by Cacti, which has already
 * defined the db_*, request-variable, and logging helpers as plain global
 * functions. Nothing here talks to a database or a network: each Cacti
 * function is declared as a stub that records the call in
 * $GLOBALS['__test_db_calls'] and hands back a safe default.
 *
 * The CI workflow checks out a pinned Cacti release next to this plugin so
 * Pest runs against Cacti's own Composer-managed vendor tree (Pest/PHPUnit)
 * instead of a vendor tree local to this plugin. The version check below
 * makes sure that checkout actually matches what tests/.cacti-version
 * expects before any plugin source is loaded.
 *
 * Guarding every declaration with function_exists() keeps this file usable
 * if a future integration suite loads real Cacti first.
 */

$cacti_root = dirname(__DIR__, 3);
$autoload   = $cacti_root . '/include/vendor/autoload.php';
$version    = $cacti_root . '/include/cacti_version';
$expected   = __DIR__ . '/.cacti-version';

if (!is_readable($autoload)) {
	throw new RuntimeException("Cacti Composer autoloader is not readable: $autoload");
}

if (!is_readable($version)) {
	throw new RuntimeException("Cacti version file is not readable: $version");
}

if (!is_readable($expected)) {
	throw new RuntimeException("Expected Cacti version file is not readable: $expected");
}

$cacti_version    = trim((string) file_get_contents($version));
$expected_version = trim((string) file_get_contents($expected));

if ($cacti_version === '') {
	throw new RuntimeException("Cacti version file is empty: $version");
}

if ($expected_version === '') {
	throw new RuntimeException("Expected Cacti version file is empty: $expected");
}

// The CI workflow tracks a moving branch (1.2.x or develop) rather than a pinned release, so any actual version is accepted.
if (!in_array($expected_version, array('1.2.x', 'develop'), true) && $cacti_version !== $expected_version) {
	throw new RuntimeException("Expected Cacti $expected_version, found $cacti_version in $version");
}

require_once $autoload;

/*
 * base_path has to point at the Cacti root two levels above this plugin:
 * intropage's source files build include paths from it at runtime.
 */
$GLOBALS['config'] = array(
	'base_path'       => $cacti_root,
	'url_path'        => '/cacti/',
	'cacti_version'   => $cacti_version,
	'cacti_server_os' => 'unix',
);

$GLOBALS['__test_db_calls'] = array();

/*
 * Tests may script query results by setting $GLOBALS['__test_query'] to a
 * callable(string $kind, string $sql, array $params) that returns the rows,
 * row or cell for that call. Unscripted calls keep the defaults below.
 */
if (!function_exists('intropage_test_query')) {
	function intropage_test_query($kind, $sql, $params, $default) {
		if (isset($GLOBALS['__test_query'])) {
			return $GLOBALS['__test_query']($kind, $sql, $params);
		}

		return $default;
	}
}

if (!function_exists('get_md5_include_js')) {
	function get_md5_include_js($path, $async = false) {
		return "<script type='text/javascript' src='" . $path . "'></script>";
	}
}

if (!function_exists('get_md5_include_css')) {
	function get_md5_include_css($path) {
		return "<link href='" . $path . "' type='text/css' rel='stylesheet'>";
	}
}

if (!function_exists('db_execute')) {
	function db_execute($sql) {
		$GLOBALS['__test_db_calls'][] = array('fn' => 'db_execute', 'sql' => $sql, 'params' => array());
		return true;
	}
}
if (!function_exists('db_execute_prepared')) {
	function db_execute_prepared($sql, $params = array()) {
		$GLOBALS['__test_db_calls'][] = array('fn' => 'db_execute_prepared', 'sql' => $sql, 'params' => $params);
		return $GLOBALS['__test_db_execute_result'] ?? true;
	}
}
if (!function_exists('db_fetch_assoc')) {
	function db_fetch_assoc($sql) {
		$GLOBALS['__test_db_calls'][] = array('fn' => 'db_fetch_assoc', 'sql' => $sql, 'params' => array());
		return intropage_test_query('assoc', $sql, array(), $GLOBALS['__test_fetch_assoc'] ?? array());
	}
}
if (!function_exists('db_fetch_assoc_prepared')) {
	function db_fetch_assoc_prepared($sql, $p = array()) {
		return intropage_test_query('assoc', $sql, $p, array());
	}
}
if (!function_exists('db_fetch_row')) {
	function db_fetch_row($sql) {
		return intropage_test_query('row', $sql, array(), $GLOBALS['__test_fetch_row'] ?? array());
	}
}
if (!function_exists('db_fetch_row_prepared')) {
	function db_fetch_row_prepared($sql, $p = array()) {
		return intropage_test_query('row', $sql, $p, array());
	}
}
if (!function_exists('db_fetch_cell')) {
	function db_fetch_cell($sql) {
		$GLOBALS['__test_cell_calls'][] = $sql;
		return intropage_test_query('cell', $sql, array(), $GLOBALS['__test_fetch_cell'] ?? '');
	}
}
if (!function_exists('db_fetch_cell_prepared')) {
	function db_fetch_cell_prepared($sql, $p = array()) {
		return intropage_test_query('cell', $sql, $p, $GLOBALS['__test_fetch_cell_prepared'] ?? '');
	}
}
if (!function_exists('db_table_exists')) {
	function db_table_exists($t) {
		return $GLOBALS['__test_tables'][$t] ?? false;
	}
}
if (!function_exists('db_index_exists')) {
	function db_index_exists($t, $i) {
		return !empty($GLOBALS['__test_indexes']["$t.$i"]);
	}
}
if (!function_exists('db_column_exists')) {
	function db_column_exists($t, $c) {
		return !empty($GLOBALS['__test_columns']["$t.$c"]);
	}
}
if (!function_exists('api_plugin_db_add_column')) {
	function api_plugin_db_add_column($p, $t, $d) {
		return true;
	}
}
if (!function_exists('api_plugin_db_table_create')) {
	function api_plugin_db_table_create($p, $t, $d) {
		$GLOBALS['__test_created_tables'][$t] = $d;

		return true;
	}
}

$GLOBALS['__test_registered_hooks'] = array();

if (!function_exists('api_plugin_register_hook')) {
	function api_plugin_register_hook($plugin, $hook, $function, $file, $subtype = '') {
		$GLOBALS['__test_registered_hooks'][] = array(
			'name'     => $plugin,
			'hook'     => $hook,
			'function' => $function,
			'file'     => $file,
		);

		return true;
	}
}

$GLOBALS['__test_registered_realms'] = array();

if (!function_exists('api_plugin_register_realm')) {
	function api_plugin_register_realm($plugin, $file, $description, $enabled) {
		$GLOBALS['__test_registered_realms'][] = array(
			'name'        => $plugin,
			'file'        => $file,
			'description' => $description,
			'enabled'     => $enabled,
		);

		return true;
	}
}

if (!function_exists('cacti_version_compare')) {
	function cacti_version_compare($a, $b, $op) {
		return version_compare((string) $a, (string) $b, $op);
	}
}

$GLOBALS['__test_augmented_roles'] = array();

if (!function_exists('auth_augment_roles')) {
	function auth_augment_roles($role, $files) {
		$GLOBALS['__test_augmented_roles'][] = array('role' => $role, 'files' => $files);
	}
}

if (!function_exists('get_selected_theme')) {
	function get_selected_theme() {
		return isset($GLOBALS['__test_theme']) ? $GLOBALS['__test_theme'] : 'modern';
	}
}

if (!function_exists('db_error')) {
	function db_error() {
		return '';
	}
}
if (!function_exists('read_config_option')) {
	function read_config_option($n, $f = false) {
		return $GLOBALS['__test_config'][$n] ?? $f;
	}
}
if (!function_exists('set_config_option')) {
	function set_config_option($n, $v) {
		$GLOBALS['__test_config'][$n] = $v;
	}
}
if (!function_exists('html_escape')) {
	function html_escape($s) {
		return htmlspecialchars($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
	}
}
/*
 * Like Cacti's __(): the last argument is the text domain and any arguments
 * between the text and the domain are sprintf() values.
 */
if (!function_exists('__')) {
	function __($t, $d = '') {
		$args = func_get_args();

		if (count($args) > 2) {
			return vsprintf($t, array_slice($args, 1, -1));
		}

		return $t;
	}
}
if (!function_exists('__esc')) {
	function __esc($t, $d = '') {
		return htmlspecialchars($t, ENT_QUOTES | ENT_HTML5, 'UTF-8');
	}
}
if (!function_exists('cacti_log')) {
	function cacti_log($m, $p = false, $t = '', $l = 0) {
		$GLOBALS['__test_cacti_log'][] = (string) $m;
	}
}
if (!function_exists('cacti_sizeof')) {
	function cacti_sizeof($a) {
		return is_array($a) ? count($a) : 0;
	}
}

/**
 * Checks whether a test-configured plugin is enabled.
 *
 * @param string $plugin The plugin name to check.
 *
 * @return bool Whether the test enabled the plugin.
 */
if (!function_exists('api_plugin_is_enabled')) {
	function api_plugin_is_enabled($plugin) {
		return $GLOBALS['__test_enabled_plugins'][$plugin] ?? false;
	}
}
if (!function_exists('cacti_count')) {
	function cacti_count($a) {
		return is_array($a) || $a instanceof Countable ? count($a) : 0;
	}
}
if (!function_exists('is_realm_allowed')) {
	function is_realm_allowed($r, $check_user = false) {
		return true;
	}
}
if (!function_exists('get_simple_device_perms')) {
	function get_simple_device_perms($user_id) {
		return $GLOBALS['__test_simple_perms'] ?? true;
	}
}
if (!function_exists('get_allowed_devices')) {
	function get_allowed_devices($sql_where, $sql_order, $sql_limit, &$total_rows, $user_id = 0, ...$rest) {
		if (!empty($GLOBALS['__test_allowed_devices_throw'])) {
			throw new RuntimeException('device lookup failed');
		}

		$rows       = $GLOBALS['__test_allowed_devices'] ?? array();
		$total_rows = count($rows);

		return $rows;
	}
}
if (!function_exists('is_graph_allowed')) {
	/**
	 * Stub for Cacti's graph permission check.
	 *
	 * @param int $local_graph_id The graph being checked.
	 * @param int $user_id        The user the check is for.
	 *
	 * @return bool $GLOBALS['__test_graph_allowed'], true by default.
	 */
	function is_graph_allowed($local_graph_id, $user_id = 0) {
		$GLOBALS['__test_graph_checks'][] = array($local_graph_id, $user_id);

		return $GLOBALS['__test_graph_allowed'] ?? true;
	}
}
if (!function_exists('read_user_setting')) {
	function read_user_setting($n, $f = false, $force = false, $user_id = 0) {
		return $GLOBALS['__test_user_setting'][$n] ?? $f;
	}
}
if (!function_exists('set_user_setting')) {
	function set_user_setting($n, $v, $user_id = 0) {
		$GLOBALS['__test_user_settings'][] = array($n, $v);
	}
}
if (!function_exists('raise_message')) {
	function raise_message($i, $t = '', $l = 0) {
		$GLOBALS['__test_messages'][] = [$i, $l];
	}
}
if (!function_exists('get_request_var')) {
	function get_request_var($n) {
		return $GLOBALS['__test_request'][$n] ?? '';
	}
}
if (!function_exists('get_nfilter_request_var')) {
	function get_nfilter_request_var($n) {
		return $GLOBALS['__test_request'][$n] ?? '';
	}
}
if (!function_exists('get_filter_request_var')) {
	function get_filter_request_var($n, $filter = FILTER_VALIDATE_INT, $options = array()) {
		// Like core, a missing variable reads as 0 for the default integer filter.
		if (!isset($GLOBALS['__test_request'][$n])) {
			return ($filter == FILTER_VALIDATE_INT && !count($options)) ? 0 : '';
		}

		return $GLOBALS['__test_request'][$n];
	}
}
if (!function_exists('isset_request_var')) {
	function isset_request_var($n) {
		return isset($GLOBALS['__test_request'][$n]);
	}
}
if (!function_exists('get_username')) {
	function get_username($id = 0) {
		return 'user' . $id;
	}
}
if (!function_exists('set_request_var')) {
	function set_request_var($n, $v) {
		$GLOBALS['__test_request'][$n] = $v;
	}
}
if (!function_exists('set_default_action')) {
	function set_default_action() {
	}
}
if (!function_exists('api_user_realm_auth')) {
	function api_user_realm_auth($r) {
		return $GLOBALS['__test_realms'][$r] ?? false;
	}
}
if (!function_exists('api_plugin_user_realm_auth')) {
	function api_plugin_user_realm_auth($r) {
		return $GLOBALS['__test_realms'][$r] ?? false;
	}
}
if (!function_exists('db_fetch_insert_id')) {
	function db_fetch_insert_id() {
		return $GLOBALS['__test_insert_id'] ?? 1;
	}
}
if (!function_exists('form_input_validate')) {
	function form_input_validate($v, $n, $r, $o, $e) {
		return $v;
	}
}
if (!function_exists('is_error_message')) {
	function is_error_message() {
		return false;
	}
}
if (!function_exists('sql_save')) {
	function sql_save($a, $t, $k = 'id') {
		$GLOBALS['__test_saves'][] = array('table' => $t, 'row' => $a);

		// like Cacti, a new row (id 0) returns its insert id
		return !empty($a['id']) ? $a['id'] : ($GLOBALS['__test_insert_id'] ?? 1);
	}
}

if (!defined('CACTI_PATH_BASE')) {
	define('CACTI_PATH_BASE', $GLOBALS['config']['base_path']);
}
if (!defined('POLLER_VERBOSITY_LOW')) {
	define('POLLER_VERBOSITY_LOW', 2);
}
if (!defined('POLLER_VERBOSITY_MEDIUM')) {
	define('POLLER_VERBOSITY_MEDIUM', 3);
}
if (!defined('POLLER_VERBOSITY_DEBUG')) {
	define('POLLER_VERBOSITY_DEBUG', 5);
}
if (!defined('POLLER_VERBOSITY_NONE')) {
	define('POLLER_VERBOSITY_NONE', 6);
}

// Message levels as Cacti's include/global_constants.php defines them
foreach (array('MESSAGE_LEVEL_INFO' => 1, 'MESSAGE_LEVEL_WARN' => 2, 'MESSAGE_LEVEL_ERROR' => 3) as $intropage_level_name => $intropage_level) {
	if (!defined($intropage_level_name)) {
		define($intropage_level_name, $intropage_level);
	}
}
unset($intropage_level_name, $intropage_level);

if (!function_exists('number_format_i18n')) {
	function number_format_i18n(mixed $number, int $decimals = 0): string {
		return number_format((float) $number, max(0, (int) $decimals), '.', ',');
	}
}

/*
 * Plugin hooks: tests set $GLOBALS['__test_hooks'][<name>] to a callable that
 * receives and returns the hook data. Without one the data passes through.
 */
if (!function_exists('api_plugin_hook_function')) {
	function api_plugin_hook_function(string $name, mixed $data = ''): mixed {
		$hook = $GLOBALS['__test_hooks'][$name] ?? null;

		return is_callable($hook) ? $hook($data) : $data;
	}
}

if (!function_exists('get_colored_device_status')) {
	function get_colored_device_status(mixed $disabled, mixed $status, int $thold_failure_count = -1, int $status_event_count = -1): string {
		// the markup core returns, so the browser fixture shows the real labels
		if ($disabled) {
			return "<span class='deviceStatus deviceDisabled'>Disabled</span>";
		}

		$labels = [1 => ['deviceDown', 'Down'], 2 => ['deviceRecovering', 'Recovering'], 3 => ['deviceUp', 'Up'], 4 => ['deviceError', 'Error']];
		[$class, $label] = $labels[(int) $status] ?? ['deviceUnknown', 'Unknown'];

		return "<span class='deviceStatus $class'>$label</span>";
	}
}

if (!function_exists('plugin_test_read_source')) {
	function plugin_test_read_source($relative_file) {
		$path = realpath(__DIR__ . '/../' . $relative_file);
		if ($path === false) {
			throw new RuntimeException("Unable to resolve required file: {$relative_file}");
		}

		$contents = file_get_contents($path);
		if ($contents === false) {
			throw new RuntimeException("Unable to read required file: {$relative_file}");
		}

		return $contents;
	}
}

/**
 * Load a plugin source file at global scope.
 *
 * Some plugin files define data as file-scope variables that the rest of
 * the plugin reads as globals, and they read $config while doing so.
 * Requiring them from inside a method would make both halves of that
 * method-local, so the require happens here and any variable the file
 * introduced is published to $GLOBALS.
 *
 * @param string $path Absolute path to the file.
 *
 * @return void
 */
function intropage_test_load($path) {
	global $config;

	$__before = get_defined_vars();

	require_once $path;

	foreach (get_defined_vars() as $__name => $__value) {
		if (!array_key_exists($__name, $__before) && strncmp($__name, '__', 2) !== 0) {
			$GLOBALS[$__name] = $__value;
		}
	}
}
