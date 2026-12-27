<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

/*
 * The Location header sent after a dashboard is added, removed or copied
 * from a shared one. Each redirect ends the request with exit, so the action
 * runs in a php-cgi child process, where the header is printed and can be
 * read. The configured url_path holds an '&', which must reach the browser
 * as '&', not as '&amp;'.
 */

require_once __DIR__ . '/../../includes/functions.php';

const INTROPAGE_REDIRECT_PAGE = '/cacti&site=1/plugins/intropage/intropage.php';

function intropage_redirect_location(string $action): string {
	$cgi = dirname(PHP_BINARY) . '/php-cgi';

	if (!is_executable($cgi)) {
		test()->markTestSkipped('php-cgi is not installed next to ' . PHP_BINARY);
	}

	$script = <<<'CHILD'
<?php
require getenv('INTROPAGE_BOOTSTRAP');
require getenv('INTROPAGE_FUNCTIONS');

if (!function_exists('get_username')) {
	function get_username($user_id) {
		return 'owner';
	}
}

$GLOBALS['__test_query'] = function ($kind, $sql, $params) {
	if ($kind === 'cell') {
		return '1';
	}

	return $kind === 'row' ? ['name' => 'Shared', 'user_id' => 60] : [];
};

$GLOBALS['__test_request'] = ['intropage_action' => getenv('INTROPAGE_ACTION')];
$_SESSION['sess_user_id']  = 51;

$redirectPage = getenv('INTROPAGE_PAGE');

intropage_actions();
CHILD;

	$tmp = tempnam(sys_get_temp_dir(), 'intropage_redirect_');

	expect($tmp)->not->toBeFalse();

	try {
		file_put_contents($tmp, $script);

		$env = getenv() + [
			'INTROPAGE_BOOTSTRAP' => realpath(__DIR__ . '/../bootstrap-unit.php'),
			'INTROPAGE_FUNCTIONS' => realpath(__DIR__ . '/../../includes/functions.php'),
			'INTROPAGE_ACTION'    => $action,
			'INTROPAGE_PAGE'      => INTROPAGE_REDIRECT_PAGE,
		];

		// With the JIT on, a coverage extension makes PHP print a startup
		// warning; the child needs neither, and any other message fails.
		$process = proc_open([$cgi, '-d', 'display_errors=stderr', '-d', 'opcache.jit=disable', $tmp], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);

		expect($process)->toBeResource();

		$output = stream_get_contents($pipes[1]);
		$errors = stream_get_contents($pipes[2]);

		fclose($pipes[1]);
		fclose($pipes[2]);
		proc_close($process);
	} finally {
		@unlink($tmp);
	}

	expect($errors)->toBe('');

	preg_match('/^Location: (.*)$/mi', (string) $output, $matches);

	expect($matches)->toHaveKey(1);

	return rtrim($matches[1], "\r");
}

describe('the dashboard redirect', function () {
	it('sends the page as a URL after a dashboard is removed', function () {
		expect(intropage_redirect_location('removepage_2'))
			->toBe(INTROPAGE_REDIRECT_PAGE . '?header=false');
	});

	it('sends the page as a URL after a dashboard is added', function () {
		expect(intropage_redirect_location('addpage_1'))
			->toBe(INTROPAGE_REDIRECT_PAGE . '?header=false');
	});

	it('sends the page as a URL after the Network Command dashboard is added', function () {
		expect(intropage_redirect_location('addcommand_1'))
			->toBe(INTROPAGE_REDIRECT_PAGE . '?header=false');
	});

	it('sends the page and the new dashboard as a URL after a shared dashboard is used', function () {
		expect(intropage_redirect_location('useshared_2_60'))
			->toBe(INTROPAGE_REDIRECT_PAGE . '?header=false&dashboard_id=1');
	});
});

describe('a dashboard action on the console page', function () {
	beforeEach(function () {
		// Cacti's index.php sets no redirect page and has already printed output.
		$GLOBALS['redirectPage']    = null;
		$GLOBALS['__test_messages'] = [];
		$GLOBALS['__test_db_calls'] = [];
		$_SESSION['sess_user_id']   = 51;
		$_SESSION['dashboard_id']   = 2;
	});

	afterEach(function () {
		unset($GLOBALS['redirectPage'], $GLOBALS['__test_request'], $GLOBALS['__test_query'], $GLOBALS['__test_messages'], $_SESSION['dashboard_id']);
	});

	it('selects the dashboard to draw and returns', function (string $action, string $message) {
		$GLOBALS['__test_request'] = ['intropage_action' => $action, 'dashboard_id' => 2];
		$GLOBALS['__test_query']   = function ($kind, $sql, $params) {
			return $kind === 'cell' ? '1' : ($kind === 'row' ? ['name' => 'Shared', 'user_id' => 60] : []);
		};

		intropage_actions();

		expect($GLOBALS['__test_request']['dashboard_id'])->toBe(1)
			->and($_SESSION['dashboard_id'])->toEqual(1)
			->and(array_column($GLOBALS['__test_messages'], 0))->toBe([$message]);
	})->with([
		'dashboard removed'               => ['removepage_2', 'dashboard_removed'],
		'dashboard added'                 => ['addpage_1', 'dashboard_added'],
		'Network Command dashboard added' => ['addcommand_1', 'dashboard_added'],
		'shared dashboard used'           => ['useshared_2_60', 'dashboard_added'],
	]);

	it('does not report the limit after adding the last allowed dashboard', function () {
		$GLOBALS['__test_request'] = ['intropage_action' => 'addpage_1', 'dashboard_id' => 2];
		$GLOBALS['__test_query']   = function ($kind, $sql, $params) {
			$added = array_filter($GLOBALS['__test_db_calls'], fn ($call) => str_contains($call['sql'], 'INSERT INTO plugin_intropage_dashboard'));

			return $kind === 'cell' ? ($added ? '9' : '8') : [];
		};

		intropage_actions();

		expect(array_column($GLOBALS['__test_messages'], 0))->toBe(['dashboard_added']);
	});
});
