<?php
declare(strict_types=1);

use ContentReactor\FabMenu\Plugin;

/**
 * @return array<string, string>
 */
function messages(string $language): array
{
	return require dirname(__DIR__, 2) . "/src/translations/$language/fab-menu.php";
}

/**
 * Every message the plugin's sources ask a translation for, with the files that ask for it.
 *
 * @return array<string, string[]>
 */
function usedMessages(): array
{
	$root = dirname(__DIR__, 2);
	$string = '(\'(?:[^\'\\\\]|\\\\.)*\'|"(?:[^"\\\\]|\\\\.)*")';
	$patterns = [
		'php' => "/Craft::t\(\s*(?:Plugin::HANDLE|self::HANDLE|'fab-menu')\s*,\s*$string/s",
		'twig' => "/$string\s*\|\s*t\(\s*'fab-menu'/s",
		'js' => "/Craft\.t\(\s*'fab-menu'\s*,\s*$string/s",
	];
	$used = [];

	foreach (['src', 'public', 'assets'] as $directory) {
		$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/$directory", FilesystemIterator::SKIP_DOTS));

		foreach ($files as $file) {
			$path = substr($file->getPathname(), strlen($root) + 1);
			$pattern = $patterns[$file->getExtension()] ?? null;

			// Not the translations themselves, and not the built scripts, which repeat what their sources say
			if ($pattern === null || str_contains($path, '/translations/') || str_contains($path, '/dist/')) {
				continue;
			}

			preg_match_all($pattern, file_get_contents($file->getPathname()), $matches);

			foreach ($matches[1] as $literal) {
				$used[stripslashes(substr($literal, 1, -1))][] = $path;
			}
		}
	}

	ksort($used);

	return $used;
}

test('has its wording in English, word for word', function () {
	foreach (messages('en') as $message => $translation) {
		expect($translation)->toBe($message);
	}
});

test('lists every message the plugin uses', function () {
	$missing = array_diff_key(usedMessages(), messages('en'));

	expect($missing)->toBe([], 'Messages without an entry in the English file: ' . json_encode($missing, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
});

test('lists no message the plugin has stopped using', function () {
	$unused = array_keys(array_diff_key(messages('en'), usedMessages()));

	expect($unused)->toBe([]);
});

test('finds messages in every kind of source', function () {
	$files = array_merge(...array_values(usedMessages()));
	$extensions = array_unique(array_map(fn(string $path) => pathinfo($path, PATHINFO_EXTENSION), $files));
	sort($extensions);

	// If the search stopped finding one of them, the tests above would pass on a fraction of the wording
	expect($extensions)->toBe(['js', 'php', 'twig'])
		->and(count(usedMessages()))->toBeGreaterThan(150);
});

test('comes in the languages it says it does', function () {
	$folders = array_map('basename', glob(dirname(__DIR__, 2) . '/src/translations/*', GLOB_ONLYDIR));
	sort($folders);

	expect($folders)->toBe(['de', 'en', 'sr-Latn']);
});

test('is translated in full', function (string $language) {
	$english = messages('en');
	$translated = messages($language);

	// Every message, in the order the English file has them
	expect(array_keys($translated))->toBe(array_keys($english));

	foreach ($translated as $message => $translation) {
		expect(trim($translation))->not->toBe('', "“{$message}” has no translation in {$language}.");
	}
})->with(['de', 'sr-Latn']);

test('says something else than the English does, bar the words the languages share', function (string $language, array $shared) {
	$same = array_keys(array_filter(messages($language), fn(string $translation, string $message): bool => $translation === $message, ARRAY_FILTER_USE_BOTH));

	// Names and loanwords. A message that was added and left as it was shows up here.
	expect($same)->toBe($shared);
})->with([
	'de' => ['de', ['Buttons', 'Desktop', 'FAB Menu', 'Horizontal', 'Icon', 'Layout', 'Link', 'Links', 'Name', 'Position', 'Tada', 'URL', '{effect} (Pro)']],
	'sr-Latn' => ['sr-Latn', ['Desktop', 'FAB Menu', 'Link', 'Tada', 'URL', '{effect} (Pro)']],
]);

test('keeps placeholders and code as they are in translations', function (string $language) {
	foreach (messages($language) as $message => $translation) {
		preg_match_all('/\{[A-Za-z]+\}|`[^`]+`/', $message, $expected);
		preg_match_all('/\{[A-Za-z]+\}|`[^`]+`/', $translation, $actual);

		// Example values inside code may be translated along, e.g. a path like `contact`, but not the code around them
		$normalize = fn(array $tokens): array => array_values(array_filter($tokens, fn(string $token): bool => !in_array($token, ['`contact`', '`kontakt`', '`#contact`', '`#kontakt`'], true)));
		$expected = $normalize($expected[0]);
		$actual = $normalize($actual[0]);
		sort($expected);
		sort($actual);

		expect($actual)->toBe($expected, "The wording for “{$message}” in {$language} changes its placeholders or code.");
	}
})->with(['de', 'sr-Latn']);

test('uses no dashes that a keyboard doesn’t have', function () {
	foreach (['en', 'de', 'sr-Latn'] as $language) {
		foreach (messages($language) as $translation) {
			expect($translation)->not->toMatch('/[\x{2013}\x{2014}]/u');
		}
	}
});

test('writes Serbian in the Latin script', function () {
	foreach (messages('sr-Latn') as $message => $translation) {
		expect($translation)->not->toMatch('/\p{Cyrillic}/u', "“{$message}” has Cyrillic letters in it.");
	}
});

test('translates through Craft', function () {
	expect(Craft::t(Plugin::HANDLE, 'Add a button', [], 'de'))->toBe('Button hinzufügen')
		->and(Craft::t(Plugin::HANDLE, 'Are you sure you want to delete “{name}” and its buttons?', ['name' => 'Kontakt'], 'de'))
		->toBe('Soll „Kontakt“ samt Buttons wirklich gelöscht werden?')
		// A language with a region goes by the file of the language
		->and(Craft::t(Plugin::HANDLE, 'Add a button', [], 'de-AT'))->toBe('Button hinzufügen')
		->and(Craft::t(Plugin::HANDLE, 'Add a button', [], 'sr-Latn'))->toBe('Dodaj dugme')
		->and(Craft::t(Plugin::HANDLE, 'Are you sure you want to delete “{name}” and its buttons?', ['name' => 'Kontakt'], 'sr-Latn'))
		->toBe('Da li ste sigurni da želite da obrišete grupu „Kontakt“ i njenu dugmad?')
		->and(Craft::t(Plugin::HANDLE, 'Add a button', [], 'en'))->toBe('Add a button');
});

test('leaves Serbian with a region, and Serbian in Cyrillic, in English', function () {
	// Yii falls back from a language with a region to its first two letters, which for Serbian is `sr`: Cyrillic by
	// default, and not a file the plugin has. So only a site whose language is `sr-Latn` itself reads the Serbian.
	expect(Craft::t(Plugin::HANDLE, 'Add a button', [], 'sr-Latn-RS'))->toBe('Add a button')
		->and(Craft::t(Plugin::HANDLE, 'Add a button', [], 'sr'))->toBe('Add a button')
		->and(Craft::t(Plugin::HANDLE, 'Add a button', [], 'sr-Cyrl'))->toBe('Add a button');
});

test('hands the control panel script the messages it shows', function () {
	$script = '';

	foreach (glob(dirname(__DIR__, 2) . '/assets/Cp/src/js/{,*/}*.js', GLOB_BRACE) as $file) {
		$script .= file_get_contents($file);
	}

	preg_match_all("/Craft\.t\(\s*'fab-menu'\s*,\s*'((?:[^'\\\\]|\\\\.)*)'/s", $script, $matches);
	$bundle = file_get_contents(dirname(__DIR__, 2) . '/public/Cp/CpAsset.php');

	expect($matches[1])->not->toBe([]);

	foreach ($matches[1] as $message) {
		expect($bundle)->toContain("'" . $message . "'");
	}
});
