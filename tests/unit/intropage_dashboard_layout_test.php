<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

/*
 * Every dashboard keeps its own layout: the order and height of a panel live
 * on its plugin_intropage_panel_dashboard placement, with the panel data row
 * only supplying the defaults for new placements.
 */

require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/database.php';

/**
 * Scripts the stored height of panels: the placement height per dashboard,
 * falling back to the panel data row height, as the COALESCE query does.
 *
 * @param array $data       panel data row id => height
 * @param array $placements "row:dashboard" => height (null inherits)
 * @param array $counts     panel data row id => ['total' => placements, 'own' => the caller's on the dashboard] (default 2 and 1)
 */
function intropage_layout_fixture(array $data, array $placements = [], array $counts = []): void {
	$GLOBALS['__test_query'] = function ($kind, $sql, $params) use ($data, $placements, $counts) {
		$GLOBALS['__test_layout_queries'][] = ['sql' => $sql, 'params' => $params];

		if (strpos($sql, 'COALESCE(pda.height, pd.height)') !== false) {
			[$user_id, $dashboard_id, $row] = $params;

			return $placements["$row:$dashboard_id"] ?? $data[$row] ?? null;
		}

		if (strpos($sql, 'SELECT COUNT(*) AS total') !== false) {
			return $counts[$params[2]] ?? ['total' => '2', 'own' => '1'];
		}

		if (strpos($sql, 'SELECT panel_id') !== false && strpos($sql, 'FROM plugin_intropage_panel_data') !== false) {
			return $kind === 'row' ? ['panel_id' => 'alert_host'] : 'alert_host';
		}

		return $kind === 'assoc' ? [] : '';
	};
}

function intropage_layout_writes(string $needle): array {
	return array_values(array_filter($GLOBALS['__test_db_calls'], fn ($call) => strpos($call['sql'], $needle) !== false));
}

beforeEach(function () {
	$GLOBALS['__test_db_calls']       = [];
	$GLOBALS['__test_layout_queries'] = [];
	$GLOBALS['__test_request']        = [];
	$GLOBALS['__test_columns']        = [];
	$GLOBALS['__test_tables']         = [];

	$_SESSION['sess_user_id'] = 41;
	$_SESSION['dashboard_id'] = 1;
});

afterEach(function () {
	unset($GLOBALS['__test_query'], $GLOBALS['__test_insert_id']);

	$GLOBALS['__test_columns'] = [];
	$GLOBALS['__test_tables']  = [];
	$GLOBALS['__test_request'] = [];
});

describe('placement height', function () {
	it('reads the height of the panel on the given dashboard', function () {
		intropage_layout_fixture([7 => 'normal'], ['7:2' => 'triple']);

		expect(intropage_placement_height(7, 41, 2))->toBe('triple')
			->and(intropage_placement_height(7, 41, 1))->toBe('normal');

		expect($GLOBALS['__test_layout_queries'][0]['params'])->toBe([41, 2, 7]);
	});

	it('falls back to normal for a missing row or an unknown value', function () {
		intropage_layout_fixture([7 => 'huge']);

		expect(intropage_placement_height(7, 41, 1))->toBe('normal')
			->and(intropage_placement_height(8, 41, 1))->toBe('normal');
	});
});

describe('resizing a panel', function () {
	it('grows only the placement on the current dashboard', function () {
		intropage_layout_fixture([7 => 'normal'], ['7:2' => 'double']);

		intropage_resize_placement(7, 41, 2, true);

		$updates = intropage_layout_writes('UPDATE plugin_intropage_panel_dashboard');

		expect($updates)->toHaveCount(1)
			->and($updates[0]['params'])->toBe(['triple', 41, 7, 2])
			->and($updates[0]['sql'])->toContain('AND dashboard_id = ?')
			->and(intropage_layout_writes('plugin_intropage_panel_data'))->toBe([]);
	});

	it('shrinks from the inherited panel height', function () {
		intropage_layout_fixture([7 => 'double']);

		intropage_resize_placement(7, 41, 3, false);

		expect(intropage_layout_writes('UPDATE plugin_intropage_panel_dashboard')[0]['params'])->toBe(['normal', 41, 7, 3]);
	});

	it('stops at the smallest and the largest height', function () {
		intropage_layout_fixture([7 => 'normal', 8 => 'triple']);

		intropage_resize_placement(7, 41, 1, false);
		intropage_resize_placement(8, 41, 1, true);

		expect($GLOBALS['__test_db_calls'])->toBe([]);
	});

	it('moves the panel data height along when this is its only placement', function () {
		intropage_layout_fixture([7 => 'double'], [], [7 => ['total' => '1', 'own' => '1']]);

		intropage_resize_placement(7, 41, 2, false);

		$data = intropage_layout_writes('UPDATE plugin_intropage_panel_data');

		expect($data)->toHaveCount(1)
			->and($data[0]['params'])->toBe(['normal', 7, 41])
			->and($data[0]['sql'])->toContain('AND user_id IN (0, ?)');

		$count = array_values(array_filter($GLOBALS['__test_layout_queries'], fn ($query) => strpos($query['sql'], 'COUNT(*) AS total') !== false));

		expect($count[0]['params'])->toBe([41, 2, 7]);
	});

	it('leaves the panel data height alone when the only placement is not the caller\'s', function () {
		intropage_layout_fixture([7 => 'double'], [], [7 => ['total' => '1', 'own' => '0']]);

		intropage_resize_placement(7, 41, 2, false);

		expect(intropage_layout_writes('UPDATE plugin_intropage_panel_data'))->toBe([]);
	});

	it('resizes on the posted dashboard', function () {
		intropage_layout_fixture([7 => 'normal']);

		$GLOBALS['__test_request'] = ['intropage_action' => 'heightmore', 'panel_id' => '7', 'dashboard_id' => '4'];

		intropage_actions();

		expect(intropage_layout_writes('UPDATE plugin_intropage_panel_dashboard')[0]['params'])->toBe(['double', 41, '7', 4]);
	});

	it('resizes on the session dashboard when none is posted', function () {
		intropage_layout_fixture([7 => 'double']);

		$_SESSION['dashboard_id']  = 3;
		$GLOBALS['__test_request'] = ['intropage_action' => 'heightless', 'panel_id' => '7'];

		intropage_actions();

		expect(intropage_layout_writes('UPDATE plugin_intropage_panel_dashboard')[0]['params'])->toBe(['normal', 41, '7', 3]);
	});
});

describe('placing a panel', function () {
	it('starts the placement from the panel data order and height', function () {
		intropage_add_placement(7, 41, 2);

		$insert = intropage_layout_writes('INSERT INTO plugin_intropage_panel_dashboard')[0];

		expect($insert['sql'])->toContain('COALESCE(?, priority), COALESCE(?, height)')
			->and($insert['sql'])->toContain('FROM plugin_intropage_panel_data')
			->and($insert['params'])->toBe([7, 41, 2, null, null, 7]);
	});

	it('copies the order and height of a shared dashboard', function () {
		$GLOBALS['__test_insert_id'] = 90;
		$GLOBALS['__test_query']     = function ($kind, $sql, $params) {
			if (strpos($sql, 'FROM plugin_intropage_panel_dashboard') !== false) {
				expect($params)->toBe([5, 12]);

				return [
					['panel_id' => '30', 'priority' => '88', 'height' => 'triple', 'panel_name' => 'alert_host', 'owner_id' => '12'],
					['panel_id' => '31', 'priority' => null, 'height' => null, 'panel_name' => 'alert_host', 'owner_id' => '12'],
				];
			}

			if (strpos($sql, 'FROM plugin_intropage_user_auth') !== false) {
				return json_encode(['alert_host' => 'on']);
			}

			return $kind === 'assoc' ? [] : '';
		};

		intropage_copy_dashboard_panels(12, 5, 41, 3);

		$data    = intropage_layout_writes('INSERT INTO plugin_intropage_panel_data');
		$inserts = intropage_layout_writes('INSERT INTO plugin_intropage_panel_dashboard');

		expect(array_column($data, 'params'))->toBe([[41, '30'], [41, '31']])
			->and($data[0]['sql'])->toContain('height')
			->and(array_column($inserts, 'params'))->toBe([
				[90, 41, 3, 88, 'triple', 90],
				[90, 41, 3, null, null, 90],
			]);
	});
});

function intropage_layout_test_update(array $panel, int $user_id): void {
	$GLOBALS['__test_layout_rendered'][] = $panel;

	$panel['data']  = 'rows for ' . $panel['height'];
	$panel['alarm'] = 'red';

	save_panel_result($panel, $user_id);
}

describe('serving a panel at the dashboard height', function () {
	beforeEach(function () {
		$GLOBALS['__test_layout_rendered'] = [];
		$GLOBALS['__test_query']           = function ($kind, $sql, $params) {
			if ($kind === 'row' && strpos($sql, 'SELECT id, data, alarm') !== false) {
				return ['id' => 7, 'data' => 'stored double rows', 'alarm' => 'green'];
			}

			return $kind === 'assoc' || $kind === 'row' ? [] : '';
		};
	});

	$panel = ['id' => 7, 'panel_id' => 'flowview_fleet_tables', 'height' => 'double', 'last' => time(), 'refresh' => 300];

	it('renders live at the placement height without storing the result', function () use ($panel) {
		$data = intropage_panel_view_data('intropage_layout_test_update', $panel, 0, false, 7, 1, 'normal');

		expect($GLOBALS['__test_layout_rendered'])->toHaveCount(1)
			->and($GLOBALS['__test_layout_rendered'][0]['height'])->toBe('normal')
			->and($GLOBALS['__test_layout_rendered'][0]['transient'])->toBeTrue()
			->and($data['data'])->toBe('rows for normal')
			->and($data['alarm'])->toBe('red')
			->and(intropage_layout_writes('UPDATE plugin_intropage_panel_data'))->toBe([])
			->and(intropage_transient_take(7))->toBeNull();
	});

	it('serves the stored result when the heights match', function () use ($panel) {
		$data = intropage_panel_view_data('intropage_layout_test_update', $panel, 0, false, 7, 1, 'double');

		expect($GLOBALS['__test_layout_rendered'])->toBe([])
			->and($data['data'])->toBe('stored double rows')
			->and($GLOBALS['__test_db_calls'])->toBe([]);
	});

	it('stores a forced update when the heights match', function () use ($panel) {
		intropage_panel_view_data('intropage_layout_test_update', $panel, 0, true, 7, 1, 'double');

		$saved = intropage_layout_writes('UPDATE plugin_intropage_panel_data');

		expect($saved)->toHaveCount(1)
			->and($saved[0]['params'])->toBe(['rows for double', 'red', 0, 7]);
	});
});

describe('reusing a transient render', function () {
	beforeEach(function () {
		$GLOBALS['__test_layout_rendered'] = [];
		$GLOBALS['__test_cache_rows']      = [];
		$GLOBALS['__test_cache_reads']     = [];
		$GLOBALS['__test_query']           = function ($kind, $sql, $params) {
			if (strpos($sql, 'FROM plugin_intropage_panel_render_cache') !== false) {
				$GLOBALS['__test_cache_reads'][] = ['sql' => $sql, 'params' => $params];

				return $GLOBALS['__test_cache_rows'][implode('|', array_slice($params, 0, 3))] ?? [];
			}

			if ($kind === 'row' && strpos($sql, 'SELECT id, data, alarm') !== false) {
				return ['id' => 7, 'data' => 'stored double rows', 'alarm' => 'green'];
			}

			return $kind === 'assoc' || $kind === 'row' ? [] : '';
		};
	});

	$panel = ['id' => 7, 'panel_id' => 'flowview_fleet_tables', 'height' => 'double', 'last' => time(), 'refresh' => 600];

	it('serves a resized chart panel from the cache without a re-render or a cache write', function () use ($panel) {
		$GLOBALS['__test_cache_rows']['7|normal|' . hash('sha256', '[]')] = ['data' => '<script ###INTROPAGE_CSP_NONCE###>chart</script>', 'alarm' => 'green'];

		$chart = $panel + ['panel' => ['data' => '<div class="chart_wrapper"></div><script type="text/javascript">bb.generate({});</script>']];

		$data = intropage_panel_view_data('intropage_layout_test_update', $chart, 0, false, 7, 1, 'normal');

		expect($GLOBALS['__test_layout_rendered'])->toBe([])
			->and($data['data'])->toBe('<script >chart</script>')
			->and($GLOBALS['__test_db_calls'])->toBe([]);
	});

	it('still refreshes a stored chart at the stored height on every load', function () use ($panel) {
		$chart = $panel + ['panel' => ['data' => '<script type="text/javascript">bb.generate({});</script>']];

		intropage_panel_view_data('intropage_layout_test_update', $chart, 0, false, 7, 1, 'double');

		expect($GLOBALS['__test_layout_rendered'])->toHaveCount(1)
			->and($GLOBALS['__test_layout_rendered'][0])->not->toHaveKey('transient')
			->and($GLOBALS['__test_cache_reads'])->toBe([]);
	});

	it('serves a render cached within the refresh interval without running the panel', function () use ($panel) {
		$hash = hash('sha256', '[]');

		$GLOBALS['__test_cache_rows']["7|normal|$hash"] = ['data' => '<script ###INTROPAGE_CSP_NONCE###>cached</script>', 'alarm' => 'yellow'];

		$data = intropage_panel_view_data('intropage_layout_test_update', $panel, 0, false, 7, 1, 'normal');

		expect($GLOBALS['__test_layout_rendered'])->toBe([])
			->and($data['data'])->toBe('<script >cached</script>')
			->and($data['alarm'])->toBe('yellow')
			->and($GLOBALS['__test_cache_reads'][0]['sql'])->toContain('rendered_at > NOW() - INTERVAL ? SECOND')
			->and($GLOBALS['__test_cache_reads'][0]['params'])->toBe([7, 'normal', $hash, 600])
			->and($GLOBALS['__test_db_calls'])->toBe([]);
	});

	it('renders and caches when nothing fresh is cached', function () use ($panel) {
		$data = intropage_panel_view_data('intropage_layout_test_update', $panel, 0, false, 7, 1, 'normal');

		$hash  = hash('sha256', '[]');
		$put   = intropage_layout_writes('REPLACE INTO plugin_intropage_panel_render_cache');
		$prune = intropage_layout_writes('DELETE FROM plugin_intropage_panel_render_cache');

		expect($GLOBALS['__test_layout_rendered'])->toHaveCount(1)
			->and($data['data'])->toBe('rows for normal')
			->and($put[0]['params'])->toBe([7, 'normal', $hash, 'rows for normal', 'red'])
			->and($prune[0]['params'])->toBe([7, 600])
			->and(intropage_layout_writes('UPDATE plugin_intropage_panel_data'))->toBe([]);
	});

	it('re-renders a forced reload even when a render is cached', function () use ($panel) {
		$GLOBALS['__test_cache_rows']['7|normal|' . hash('sha256', '[]')] = ['data' => 'cached', 'alarm' => 'yellow'];

		$data = intropage_panel_view_data('intropage_layout_test_update', $panel, 0, true, 7, 1, 'normal');

		expect($GLOBALS['__test_cache_reads'])->toBe([])
			->and($GLOBALS['__test_layout_rendered'])->toHaveCount(1)
			->and($data['data'])->toBe('rows for normal')
			->and(intropage_layout_writes('REPLACE INTO plugin_intropage_panel_render_cache'))->toHaveCount(1);
	});

	it('keeps separate entries per height and per filter values', function () use ($panel) {
		$normal   = intropage_render_cache_key($panel + ['vars' => []]);
		$triple   = intropage_render_cache_key(['height' => 'triple'] + $panel + ['vars' => []]);
		$filtered = intropage_render_cache_key($panel + ['vars' => ['site' => [2]]]);

		expect($normal[1])->toBe('double')
			->and($triple[1])->toBe('triple')
			->and($normal[2])->toBe($triple[2])
			->and($filtered[2])->not->toBe($normal[2])
			->and($filtered[0])->toBe(7);
	});

	it('prunes stale and orphaned renders once the table exists', function () {
		intropage_purge_render_cache(50);

		expect($GLOBALS['__test_db_calls'])->toBe([]);

		$GLOBALS['__test_tables'] = ['plugin_intropage_panel_render_cache' => true];

		intropage_purge_render_cache(50);

		expect($GLOBALS['__test_db_calls'][0]['sql'])->toContain('INTERVAL 1 DAY')
			->and($GLOBALS['__test_db_calls'][0]['sql'])->toContain('NOT IN (SELECT id FROM plugin_intropage_panel_data)')
			->and($GLOBALS['__test_db_calls'][0]['sql'])->toContain('LIMIT 50');
	});
});

function intropage_cache_iso_update(array $panel, int $user_id): void {
	$panel['data']  = 'devices of ' . $_SESSION['sess_user_id'];
	$panel['alarm'] = 'green';

	save_panel_result($panel, $user_id);
}

it('never serves one user\'s render of a user-level panel to another user', function () {
	$cache = [];

	$GLOBALS['__test_query'] = function ($kind, $sql, $params) use (&$cache) {
		if (strpos($sql, 'FROM plugin_intropage_panel_render_cache') !== false) {
			return $cache[implode('|', array_slice($params, 0, 3))] ?? [];
		}

		return $kind === 'assoc' || $kind === 'row' ? [] : '';
	};

	$base = ['panel_id' => 'alert_host', 'height' => 'double', 'last' => time(), 'refresh' => 600];

	$_SESSION['sess_user_id'] = 41;
	intropage_panel_view_data('intropage_cache_iso_update', ['id' => 11] + $base, 41, false, 41, 1, 'normal');

	foreach (intropage_layout_writes('REPLACE INTO plugin_intropage_panel_render_cache') as $put) {
		[$id, $height, $hash, $data, $alarm] = $put['params'];
		$cache["$id|$height|$hash"] = ['data' => $data, 'alarm' => $alarm];
	}

	$_SESSION['sess_user_id'] = 42;
	$b = intropage_panel_view_data('intropage_cache_iso_update', ['id' => 12] + $base, 42, false, 42, 1, 'normal');

	expect($cache)->toHaveCount(1)
		->and($b['data'])->toBe('devices of 42');
});

function intropage_cache_throwing_update(array $panel, int $user_id): void {
	throw new RuntimeException('panel failed as user ' . $_SESSION['sess_user_id']);
}

function intropage_cache_settings_update(array $panel, int $user_id): void {
	$panel['data']  = 'timespan ' . ($_SESSION['sess_user_config_array']['intropage_timespan'] ?? 'of user 0');
	$panel['alarm'] = 'green';

	save_panel_result($panel, $user_id);
}

function intropage_cache_session_probe(array $panel, int $user_id): void {
	$GLOBALS['__test_render_session'][] = $_SESSION;

	$_SESSION['written_by_panel'] = true;
}

function intropage_cache_nested_update(array $panel, int $user_id): void {
	$GLOBALS['__test_render_session'][] = $_SESSION['sess_user_id'];

	intropage_panel_render('intropage_cache_session_probe', $panel, 0);

	$GLOBALS['__test_render_session'][] = $_SESSION['sess_user_id'];
}

/**
 * Keeps an active PHP session in memory for the tests, so starting one
 * neither writes files nor sends headers.
 */
final class IntropageMemorySession implements SessionHandlerInterface, SessionIdInterface, SessionUpdateTimestampHandlerInterface {
	public function create_sid(): string {
		return 'intropagetest' . bin2hex(random_bytes(8));
	}

	public function validateId(string $id): bool {
		return true;
	}

	public function updateTimestamp(string $id, string $data): bool {
		return true;
	}

	public function open(string $path, string $name): bool {
		return true;
	}

	public function close(): bool {
		return true;
	}

	public function read(string $id): string {
		return '';
	}

	public function write(string $id, string $data): bool {
		return true;
	}

	public function destroy(string $id): bool {
		return true;
	}

	public function gc(int $max_lifetime): int {
		return 0;
	}
}

/**
 * Runs $test with an active PHP session holding the current $_SESSION.
 */
function intropage_with_active_session(callable $test): void {
	$viewer = $_SESSION ?? [];

	ini_set('session.use_cookies', '0');
	ini_set('session.cache_limiter', '');
	session_set_save_handler(new IntropageMemorySession(), false);
	session_start();

	$_SESSION = $viewer;

	try {
		$test();
	} finally {
		session_abort();

		$_SESSION = $viewer;
	}
}

function intropage_cache_realm_update(array $panel, int $user_id): void {
	// Follows core's is_realm_allowed() cache: answer from the session, else
	// look up (user 0 has no realms) and remember the answer in the session.
	if (!isset($_SESSION['sess_user_realms'][7])) {
		$_SESSION['sess_user_realms'][7] = false;
	}

	$tree = isset($_SESSION['sess_tree_perms']) ? 'viewer tree' : 'no tree';

	$panel['data']  = 'realm7 ' . var_export($_SESSION['sess_user_realms'][7], true) . ', ' . $tree;
	$panel['alarm'] = 'green';

	$GLOBALS['__test_realm_seen'][] = $panel['data'];

	save_panel_result($panel, $user_id);

	if (!empty($GLOBALS['__test_realm_throw'])) {
		throw new RuntimeException('failed after reading the realms');
	}
}

describe('rendering a system panel for a dashboard view', function () {
	beforeEach(function () {
		$GLOBALS['__test_query'] = function ($kind, $sql, $params) {
			return $kind === 'assoc' || $kind === 'row' ? [] : '';
		};
	});

	$system = ['id' => 7, 'panel_id' => 'flowview_fleet_tables', 'height' => 'double', 'last' => time(), 'refresh' => 600];

	it('renders as user 0 whoever views it and restores the viewer', function () use ($system) {
		$_SESSION['sess_user_id'] = 41;
		$a = intropage_panel_view_data('intropage_cache_iso_update', $system, 0, false, 41, 1, 'normal');

		expect($_SESSION['sess_user_id'])->toBe(41);

		$_SESSION['sess_user_id'] = 42;
		$b = intropage_panel_view_data('intropage_cache_iso_update', $system, 0, false, 42, 1, 'normal');

		expect($_SESSION['sess_user_id'])->toBe(42)
			->and($a['data'])->toBe('devices of 0')
			->and($b['data'])->toBe($a['data']);
	});

	it('restores the viewer when the update function throws', function () use ($system) {
		$_SESSION['sess_user_id'] = 42;

		expect(fn () => intropage_panel_view_data('intropage_cache_throwing_update', $system, 0, true, 42, 1, 'normal'))
			->toThrow(RuntimeException::class, 'panel failed as user 0');

		expect($_SESSION['sess_user_id'])->toBe(42);
	});

	it('also stores a forced system panel update as user 0', function () use ($system) {
		$_SESSION['sess_user_id'] = 42;

		intropage_panel_view_data('intropage_cache_iso_update', $system, 0, true, 42, 1, 'double');

		expect(intropage_layout_writes('UPDATE plugin_intropage_panel_data')[0]['params'][0])->toBe('devices of 0')
			->and($_SESSION['sess_user_id'])->toBe(42);
	});

	it('does not read the cached settings of the viewer and restores them', function () use ($system) {
		$_SESSION['sess_user_id'] = 41;
		$_SESSION['sess_user_config_array'] = ['intropage_timespan' => 3600];
		$a = intropage_panel_view_data('intropage_cache_settings_update', $system, 0, false, 41, 1, 'normal');

		expect($_SESSION['sess_user_config_array'])->toBe(['intropage_timespan' => 3600]);

		$_SESSION['sess_user_id'] = 42;
		$_SESSION['sess_user_config_array'] = ['intropage_timespan' => 86400];
		$b = intropage_panel_view_data('intropage_cache_settings_update', $system, 0, false, 42, 1, 'normal');

		expect($a['data'])->toBe('timespan of user 0')
			->and($b['data'])->toBe($a['data'])
			->and($_SESSION['sess_user_config_array'])->toBe(['intropage_timespan' => 86400])
			->and($_SESSION['sess_user_id'])->toBe(42);

		unset($_SESSION['sess_user_config_array']);
	});

	it('hides the viewer\'s cached realms and settings while it renders and restores the session', function () {
		$GLOBALS['__test_render_session'] = [];

		$viewer = [
			'sess_user_id'           => 42,
			'sess_user_realms'       => [8 => 8, 1043 => 1043],
			'sess_user_config_array' => ['intropage_timespan' => 86400],
			'sess_auth_names'        => ['index.php' => 8],
			'sess_tree_perms'        => [1 => true],
			'sess_simple_perms'      => true,
			'sess_user_perms_key'    => 'k42',
			'sess_config_array'      => ['intropage_timespan' => 3600],
			'selected_theme'         => 'midwinter',
			'sess_user_language'     => 'de-DE',
			'dashboard_id'           => 3,
		];

		$_SESSION = $viewer;

		expect(intropage_panel_render('intropage_cache_session_probe', ['id' => 7], 0))->toBeTrue();

		expect($GLOBALS['__test_render_session'][0])->toBe(['sess_user_id' => 0, 'dashboard_id' => 3])
			->and($_SESSION)->toBe($viewer);
	});

	it('restores the outer viewer after a nested render', function () {
		$GLOBALS['__test_render_session'] = [];

		$_SESSION = ['sess_user_id' => 42, 'sess_user_realms' => [8 => 8]];

		intropage_panel_render('intropage_cache_nested_update', ['id' => 7], 0);

		expect($GLOBALS['__test_render_session'][0])->toBe(0)
			->and($GLOBALS['__test_render_session'][1])->toBe(['sess_user_id' => 0])
			->and($GLOBALS['__test_render_session'][2])->toBe(0)
			->and($_SESSION)->toBe(['sess_user_id' => 42, 'sess_user_realms' => [8 => 8]]);
	});

	it('does not render a system panel while the session is still active', function () {
		$GLOBALS['__test_render_session'] = [];

		$_SESSION = ['sess_user_id' => 42, 'sess_user_realms' => [8 => 8]];

		intropage_with_active_session(function () {
			expect(intropage_panel_render('intropage_cache_session_probe', ['id' => 7], 0))->toBeFalse()
				->and($GLOBALS['__test_render_session'])->toBe([])
				->and($_SESSION['sess_user_id'])->toBe(42);

			// A user-level panel still renders in the viewer's session.
			expect(intropage_panel_render('intropage_cache_session_probe', ['id' => 8], 42))->toBeTrue()
				->and($GLOBALS['__test_render_session'][0]['sess_user_id'])->toBe(42);
		});

		$_SESSION = ['sess_user_id' => 41];
	});

	it('answers realms and permissions for user 0 for every viewer and leaves each viewer\'s caches as they were', function (bool $throws) use ($system) {
		$GLOBALS['__test_realm_throw'] = $throws;
		$GLOBALS['__test_realm_seen']  = [];

		$render = function () use ($system, $throws) {
			try {
				intropage_panel_view_data('intropage_cache_realm_update', $system, 0, true, (int) $_SESSION['sess_user_id'], 1, 'normal');

				expect($throws)->toBeFalse();
			} catch (RuntimeException $e) {
				expect($throws)->toBeTrue();
			}
		};

		$viewer41 = ['sess_user_id' => 41, 'sess_user_realms' => [7 => true], 'sess_tree_perms' => [3 => true]];
		$viewer42 = ['sess_user_id' => 42];

		$_SESSION = $viewer41;
		$render();

		expect($_SESSION)->toBe($viewer41);

		$_SESSION = $viewer42;
		$render();

		expect($_SESSION)->toBe($viewer42)
			->and($GLOBALS['__test_realm_seen'])->toBe(['realm7 false, no tree', 'realm7 false, no tree']);

		unset($GLOBALS['__test_realm_throw'], $GLOBALS['__test_realm_seen'], $GLOBALS['intropage_transient_results']);
		$_SESSION = ['sess_user_id' => 41, 'dashboard_id' => 1];
	})->with(['returns' => [false], 'throws' => [true]]);

	it('removes a session user the viewer did not have', function () {
		unset($_SESSION['sess_user_id']);

		intropage_panel_render('intropage_cache_iso_update', ['id' => 7, 'height' => 'normal'], 0);

		expect($_SESSION)->not->toHaveKey('sess_user_id')
			->and(intropage_layout_writes('UPDATE plugin_intropage_panel_data')[0]['params'][0])->toBe('devices of 0');

		$_SESSION['sess_user_id'] = 41;
	});
});

function intropage_cache_timespan_update(array $panel, int $user_id, $timespan = null): void {
	$GLOBALS['__test_timespan_renders'][] = [$panel['panel_id'], $user_id, $timespan, $_SESSION['sess_user_id'] ?? null];
}

describe('changing the timespan', function () {
	beforeEach(function () {
		$GLOBALS['__test_query'] = function ($kind, $sql, $params) {
			return $kind === 'assoc' || $kind === 'row' ? [] : '';
		};
		$GLOBALS['__test_tables'] = ['plugin_intropage_panel_render_cache' => true];
	});

	it('drops the cached renders of the user\'s own panels from either selector', function (string $variable) {
		$GLOBALS['__test_request'] = [$variable => 'timespan_7200'];

		$variable === 'intropage_action' ? intropage_actions() : intropage_actions_timespan();

		$forget = intropage_layout_writes('DELETE rc');

		expect($forget)->toHaveCount(1)
			->and($forget[0]['params'])->toBe([41])
			->and($forget[0]['sql'])->toContain('WHERE pd.user_id = ?');
	})->with(['intropage_action', 'intropage_action_timespan']);

	it('re-renders the user\'s own trend panels with the timespan and leaves system panels to the poller', function (string $variable) {
		$GLOBALS['__test_timespan_renders'] = [];
		$GLOBALS['__test_query']            = function ($kind, $sql, $params) {
			if ($kind === 'assoc' && strpos($sql, 'SELECT DISTINCT ipd.id, ipd.user_id') !== false) {
				expect($params)->toBe([41, 41]);

				return [['id' => 5, 'user_id' => 41], ['id' => 6, 'user_id' => 0]];
			}

			if ($kind === 'row' && strpos($sql, 'FROM plugin_intropage_panel_definition') !== false) {
				return ['panel_id' => $params[0], 'name' => $params[0], 'level' => $params[0] === 'system_trend' ? 0 : 1, 'refresh' => 300, 'trefresh' => 300,
					'priority' => 1, 'alarm' => 'grey', 'height' => 'normal', 'update_func' => 'intropage_cache_timespan_update', 'trends_func' => 'intropage_cache_timespan_update'];
			}

			if ($kind === 'row' && strpos($sql, 'FROM plugin_intropage_panel_data') !== false) {
				$rows = [
					5 => ['id' => 5, 'panel_id' => 'user_trend', 'user_id' => 41],
					6 => ['id' => 6, 'panel_id' => 'system_trend', 'user_id' => 0],
				];

				return $rows[$params[0]] + ['ts' => time(), 'refresh_interval' => 300, 'trend_interval' => 300, 'height' => 'normal', 'alarm' => 'grey'];
			}

			return $kind === 'assoc' || $kind === 'row' ? [] : '';
		};

		$_SESSION['sess_user_id']  = 41;
		$GLOBALS['__test_request'] = [$variable => 'timespan_7200'];

		intropage_with_active_session(function () use ($variable) {
			$variable === 'intropage_action' ? intropage_actions() : intropage_actions_timespan();
		});

		expect($GLOBALS['__test_timespan_renders'])->toEqual([['user_trend', 41, 7200, 41]]);
	})->with(['intropage_action', 'intropage_action_timespan']);

	it('leaves the renders alone without a user or the table', function () {
		intropage_render_cache_forget_user(0);

		$GLOBALS['__test_tables'] = [];

		intropage_render_cache_forget_user(41);

		expect($GLOBALS['__test_db_calls'])->toBe([]);
	});
});

describe('rendering a dashboard', function () {
	it('sizes the panel shell with the height on that dashboard', function () {
		intropage_layout_fixture([7 => 'normal'], ['7:2' => 'double']);

		ob_start();
		intropage_create_panel(7, 2);
		$html = ob_get_clean();

		expect($html)->toContain('id="panel_7" class="panel_2_1 grid_item"');
	});
});

describe('upgrade to per-dashboard layouts', function () {
	it('adds the height column and seeds the placements from the panel data', function () {
		$GLOBALS['__test_tables'] = ['plugin_intropage_panel_dashboard' => true];

		intropage_upgrade_layouts_per_dashboard();

		$update = intropage_layout_writes('UPDATE plugin_intropage_panel_dashboard');

		expect($update)->toHaveCount(1)
			->and($update[0]['sql'])->toContain('SET pda.height = pd.height')
			->and($update[0]['sql'])->toContain('IF(IFNULL(pda.priority, 0) = 0, pd.priority, pda.priority)');
	});

	it('does nothing once the column exists or without the table', function () {
		$GLOBALS['__test_tables']  = ['plugin_intropage_panel_dashboard' => true];
		$GLOBALS['__test_columns'] = ['plugin_intropage_panel_dashboard.height' => true];

		intropage_upgrade_layouts_per_dashboard();

		$GLOBALS['__test_tables'] = [];

		intropage_upgrade_layouts_per_dashboard();

		expect($GLOBALS['__test_db_calls'])->toBe([]);
	});
});
