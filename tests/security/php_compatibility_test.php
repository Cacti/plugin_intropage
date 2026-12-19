<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

/*
 * Guard intropage runtime code against functions introduced after PHP 8.1.
 * Tokens are inspected rather than raw text so comments and string literals
 * cannot trigger a false positive.
 */

describe('post-8.1 functions stay out of intropage runtime code', function () {
	// 8.2 and later only. PHP 8.1 functions (including array_is_list(),
	// enum_exists(), fsync(), and fdatasync()) are allowed.
	$laterThan81 = [
		'json_validate',
		'mb_str_pad',
		'str_increment',
		'str_decrement',
		'array_find',
		'array_any',
		'array_all',
		'array_first',
		'array_last',
	];

	$calledFunctions = function (string $path): array {
		$source = file_get_contents($path);

		if ($source === false) {
			throw new RuntimeException("Unable to read runtime PHP file: {$path}");
		}

		$tokens = token_get_all($source);
		$called = [];

		// T_NAME_FULLY_QUALIFIED covers \\str_contains(); it is 8.0+, so guard it.
		$nameTokens = [T_STRING];

		if (defined('T_NAME_FULLY_QUALIFIED')) {
			$nameTokens[] = T_NAME_FULLY_QUALIFIED;
			$nameTokens[] = T_NAME_QUALIFIED;
		}

		$total = count($tokens);

		foreach ($tokens as $index => $token) {
			if (!is_array($token) || !in_array($token[0], $nameTokens, true)) {
				continue;
			}

			// A polyfill declares the name; that is not a call to it.
			$isDeclaration = false;

			for ($back = $index - 1; $back >= 0; $back--) {
				$prior = $tokens[$back];

				if (is_array($prior) && in_array($prior[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
					continue;
				}

				$isDeclaration = is_array($prior) && $prior[0] === T_FUNCTION;

				break;
			}

			if ($isDeclaration) {
				continue;
			}

			// Only count it as a call when the next non-whitespace token is '('.
			for ($next = $index + 1; $next < $total; $next++) {
				$peek = $tokens[$next];

				if (is_array($peek) && $peek[0] === T_WHITESPACE) {
					continue;
				}

				if ($peek === '(') {
					$called[strtolower(ltrim($token[1], '\\'))] = true;
				}

				break;
			}
		}

		return array_keys($called);
	};

	$runtimeFiles = function (): array {
		$root  = dirname(__DIR__, 2);
		$found = [];

		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
		);

		foreach ($iterator as $file) {
			$path = $file->getPathname();

			if (substr($path, -4) !== '.php') {
				continue;
			}

			$relative = ltrim(str_replace($root, '', $path), '/');

			// Match nested trees too, not only a top-level tests/ or vendor/.
			if (preg_match('#(^|/)(tests|vendor)/#', $relative)) {
				continue;
			}

			$found[$relative] = $path;
		}

		ksort($found);

		return $found;
	};

	it('finds runtime files to scan', function () use ($runtimeFiles) {
		expect(count($runtimeFiles()))->toBeGreaterThan(0);
	});

	it('calls no functions newer than PHP 8.1', function () use ($runtimeFiles, $calledFunctions, $laterThan81) {
		$offenders = [];

		foreach ($runtimeFiles() as $relative => $path) {
			$found = array_intersect($calledFunctions($path), $laterThan81);

			if ($found !== []) {
				$offenders[] = $relative . ': ' . implode(', ', $found);
			}
		}

		expect($offenders)->toBe([]);
	});
});
