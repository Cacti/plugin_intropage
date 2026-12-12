<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

/*
 * The poller renders the due panels of every user in one process and only
 * switches $_SESSION['sess_user_id'] between them. Cacti 1.2.29 to 1.2.31
 * cache permissions and user settings in the session without the user they
 * belong to, so each poller render has to start without the caches the
 * previous user's render left behind.
 */

require_once __DIR__ . '/../../includes/functions.php';

/**
 * Follows get_simple_graph_perms() of Cacti 1.2.29 to 1.2.31: answers from
 * $_SESSION['sess_simple_perms'] before it looks at the user id it was given.
 *
 * @param int $user_id The user to check.
 *
 * @return bool True when the user may see every graph.
 */
function intropage_poller_cache_simple_perms(int $user_id): bool {
	if (isset($_SESSION['sess_simple_perms'])) {
		return $_SESSION['sess_simple_perms'];
	}

	$_SESSION['sess_simple_perms'] = $GLOBALS['__test_core_simple_perms'][$user_id];

	return $_SESSION['sess_simple_perms'];
}

/**
 * Follows read_user_setting() of Cacti 1.2.29 to 1.2.31 called without a
 * user: the value is cached in $_SESSION['sess_user_config_array'] by setting
 * name only.
 *
 * @param string $name The setting name.
 *
 * @return string The setting value of the session user.
 */
function intropage_poller_cache_user_setting(string $name): string {
	if (!isset($_SESSION['sess_user_config_array'][$name])) {
		$_SESSION['sess_user_config_array'][$name] = $GLOBALS['__test_core_user_settings'][$_SESSION['sess_user_id']][$name];
	}

	return $_SESSION['sess_user_config_array'][$name];
}

/**
 * Panel update function that scopes its result with the cached permission
 * and user setting, like the graph and device panels do through core.
 *
 * @param array $panel   The panel being rendered.
 * @param int   $user_id The user the panel data belongs to.
 *
 * @return int 0, as panel update functions return on success.
 */
function intropage_poller_cache_update(array $panel, int $user_id): int {
	$scope  = intropage_poller_cache_simple_perms($user_id) ? 'all graphs' : 'permitted graphs';
	$hidden = intropage_poller_cache_user_setting('hide_disabled') === 'on' ? 'disabled hidden' : 'disabled shown';

	$GLOBALS['__test_poller_seen'][$user_id] = $scope . ', ' . $hidden;

	if (!empty($GLOBALS['__test_poller_throw'])) {
		throw new RuntimeException('panel failed');
	}

	return 0;
}

describe('rendering user panels from the poller', function () {
	beforeEach(function () {
		$GLOBALS['__test_core_simple_perms']  = [41 => true, 42 => false];
		$GLOBALS['__test_core_user_settings'] = [
			41 => ['hide_disabled' => 'on'],
			42 => ['hide_disabled' => ''],
		];
		$GLOBALS['__test_poller_seen']  = [];
		$GLOBALS['__test_poller_throw'] = false;

		// A session key that is not a core cache, which the renders must keep.
		$_SESSION = ['sess_user_id' => 0, 'intropage_panel_library' => ['graph_host' => []]];
	});

	afterEach(function () {
		unset($GLOBALS['__test_core_simple_perms'], $GLOBALS['__test_core_user_settings'], $GLOBALS['__test_poller_seen'], $GLOBALS['__test_poller_throw']);

		$_SESSION = ['sess_user_id' => 41, 'dashboard_id' => 1];
	});

	/**
	 * Renders the panel of user 41 and then of user 42 the way the poller
	 * loop does: impersonate the row's user, then run the update function.
	 *
	 * @param callable $render Runs one panel update for a user id.
	 *
	 * @return void
	 */
	$poll = function (callable $render): void {
		foreach ([41, 42] as $user_id) {
			$render(intropage_poller_impersonate($user_id));
		}
	};

	it('leaks the first user\'s cached permissions when only the session user is switched', function () use ($poll) {
		// Negative control: the old poller loop called the update function directly.
		$poll(fn (int $user_id) => intropage_poller_cache_update(['panel_id' => 'graph_host'], $user_id));

		expect($GLOBALS['__test_poller_seen'][42])->toBe('all graphs, disabled hidden');
	});

	it('scopes each user\'s panel with that user\'s own permissions and settings', function () use ($poll) {
		$poll(fn (int $user_id) => intropage_poller_render('intropage_poller_cache_update', ['panel_id' => 'graph_host'], $user_id));

		expect($GLOBALS['__test_poller_seen'])->toBe([
			41 => 'all graphs, disabled hidden',
			42 => 'permitted graphs, disabled shown',
		]);
	});

	it('returns the update function result and puts the poller session back', function () {
		$_SESSION['sess_user_id']           = 41;
		$_SESSION['sess_simple_perms']      = true;
		$_SESSION['sess_user_config_array'] = ['hide_disabled' => 'on'];
		$before                             = $_SESSION;

		expect(intropage_poller_render('intropage_poller_cache_update', ['panel_id' => 'graph_host'], 42))->toBe(0)
			->and($GLOBALS['__test_poller_seen'][42])->toBe('permitted graphs, disabled shown')
			->and($_SESSION)->toBe($before);
	});

	it('puts the poller session back when the update function throws', function () {
		$GLOBALS['__test_poller_throw'] = true;

		$before = $_SESSION;

		expect(fn () => intropage_poller_render('intropage_poller_cache_update', ['panel_id' => 'graph_host'], 41))
			->toThrow(RuntimeException::class, 'panel failed');

		expect($_SESSION)->toBe($before);
	});

	it('hides every core cache key while the panel renders', function () {
		$cached = [
			'sess_user_realms'           => [8 => true],
			'sess_user_config_array'     => ['hide_disabled' => 'on'],
			'sess_config_array'          => ['log_verbosity' => 2],
			'sess_auth_names'            => ['graph_view.php' => 7],
			'sess_tree_perms'            => [1 => true],
			'sess_simple_perms'          => true,
			'sess_simple_template_perms' => true,
			'selected_theme'             => 'modern',
			'sess_user_language'         => 'de-DE',
			'sess_user_perms_key'        => 'k41',
		];

		$_SESSION = ['sess_user_id' => 41, 'intropage_panel_library' => ['graph_host' => []]] + $cached;
		$before   = $_SESSION;

		$seen = intropage_render_as_session_user(42, fn () => $_SESSION);

		expect($seen)->toBe(['sess_user_id' => 42, 'intropage_panel_library' => ['graph_host' => []]])
			->and($_SESSION)->toBe($before);
	});
});
