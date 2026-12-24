<?php
declare(strict_types=1);

use ContentReactor\FabMenu\Models\Appearance;
use ContentReactor\FabMenu\Plugin;
use ContentReactor\FabMenu\Services\Animations;
use ContentReactor\FabMenu\Web\Assets\Front\FrontAsset;
use yii\base\Event;

/**
 * @return array<string, mixed> What a group's markup tells the script
 */
function scriptConfig(string $html): array
{
	preg_match('/data-crfab-config=(["\'])(.*?)\1/s', $html, $match);

	return isset($match[2]) ? json_decode(html_entity_decode($match[2], ENT_QUOTES), true) : [];
}

/**
 * @return string The markup of a group whose animation is the flip a project registered
 */
function flipGroup(array $appearance = []): string
{
	return plugin()->getFrontend()->renderGroup(makeGroup(['appearance' => ['animation' => 'flip', ...$appearance]]));
}

test('lists its own effects, then the ones a project registered', function () {
	registerFlip();
	$animations = plugin()->getAnimations();

	expect(array_keys($animations->getAllAnimations()))->toBe(['pulse', 'bounce', 'wiggle', 'shake', 'swing', 'tada', 'heartbeat', 'rubberband', 'flip'])
		->and($animations->getHandles())->toBe(['none', 'pulse', 'bounce', 'wiggle', 'shake', 'swing', 'tada', 'heartbeat', 'rubberband', 'flip'])
		->and($animations->getAnimation('none'))->toBeNull()
		->and($animations->getAnimation('spin'))->toBeNull();

	$flip = $animations->getAnimation('flip');

	expect($flip->handle)->toBe('flip')
		->and($flip->label)->toBe('Flip')
		->and($flip->isRegistered())->toBeTrue()
		// Named after its handle, unless it says otherwise
		->and($flip->keyframes)->toBe('crfab-flip')
		->and($flip->css)->toBe('@keyframes crfab-flip { to { transform: rotateY(360deg); } }')
		// An effect that is registered is for both editions
		->and($flip->pro)->toBeFalse();
});

test('takes an effect as a label alone, or with the keyframes it names', function () {
	registerFlip('Flip over');
	registerFlip(['keyframes' => 'site-barrel-roll'], 'barrel-roll');
	$animations = plugin()->getAnimations();

	// Keyframes the site's stylesheet has
	expect($animations->getAnimation('flip')->label)->toBe('Flip over')
		->and($animations->getAnimation('flip')->keyframes)->toBe('crfab-flip')
		->and($animations->getAnimation('flip')->css)->toBeNull()
		->and($animations->getCss($animations->getAnimation('flip')))->toBeNull()
		// And a name from its handle for one that brings none
		->and($animations->getAnimation('barrel-roll')->label)->toBe('Barrel Roll')
		->and($animations->getAnimation('barrel-roll')->keyframes)->toBe('site-barrel-roll');
});

test('leaves out what can’t be an effect', function (string|int $handle, mixed $definition) {
	registerFlip($definition, $handle);

	expect(array_keys(plugin()->getAnimations()->getAllAnimations()))->toBe(['pulse', 'bounce', 'wiggle', 'shake', 'swing', 'tada', 'heartbeat', 'rubberband']);
})->with([
	'a handle that is no handle' => ['Flip It', 'Flip'],
	'a handle with markup in it' => ['flip"><script>', 'Flip'],
	'a place in a list for a handle' => [0, 'Flip'],
	'the handle of nothing' => ['none', 'Nothing'],
	'something that is no definition' => ['flip', 42],
	'keyframes CSS wouldn’t take' => ['flip', ['keyframes' => '1 flip; color: red']],
	'keyframes that are none' => ['flip', ['keyframes' => 'none']],
]);

test('keeps its own effects as they are, whatever is registered under their handles', function () {
	registerFlip(['label' => 'My tada', 'keyframes' => 'my-tada'], 'tada');

	$tada = plugin()->getAnimations()->getAnimation('tada');

	// Still the plugin's, and still one that comes with Pro
	expect($tada->label)->toBe('Tada')
		->and($tada->isRegistered())->toBeFalse()
		->and($tada->pro)->toBeTrue();
});

test('reads the CSS of an effect from a file', function () {
	$file = Craft::$app->getPath()->getTempPath() . '/crfab-flip.css';
	file_put_contents($file, "\n@keyframes crfab-flip { to { transform: rotateY(360deg); } }\n");
	Craft::setAlias('@crfabCss', dirname($file));

	registerFlip(['label' => 'Flip', 'css' => '@crfabCss/crfab-flip.css']);
	registerFlip(['label' => 'Lost', 'css' => '@crfabCss/nothing-here.css'], 'lost');
	$animations = plugin()->getAnimations();

	try {
		expect($animations->getCss($animations->getAnimation('flip')))->toBe('@keyframes crfab-flip { to { transform: rotateY(360deg); } }')
			// An effect whose file is gone is one whose keyframes are the site's to bring
			->and($animations->getCss($animations->getAnimation('lost')))->toBeNull()
			->and($animations->getCss($animations->getAnimation('bounce')))->toBeNull();
	} finally {
		unlink($file);
	}
});

test('lets a group have an effect that is registered, and no other', function () {
	$appearance = new Appearance();
	$appearance->animation = 'flip';

	expect($appearance->validate())->toBeFalse()
		->and($appearance->hasErrors('animation'))->toBeTrue()
		->and($appearance->getAnimation())->toBeNull();

	registerFlip();
	$appearance = new Appearance();
	$appearance->animation = 'flip';

	expect($appearance->validate())->toBeTrue()
		->and($appearance->getAnimation()->handle)->toBe('flip')
		->and($appearance->hasProAnimation())->toBeFalse();
});

test('plays a registered effect by the name of its keyframes, with the CSS it comes with on the page', function () {
	registerFlip();

	$html = flipGroup();
	$view = Craft::$app->getView();

	expect($html)->toContain('--crfab-anim-name: crfab-flip;')
		// Not as a class, which is how the stylesheet knows its own
		->not->toContain('crfab--flip')
		->and($view->css)->toHaveKey('crfab-animation-flip')
		->and($view->css['crfab-animation-flip'])->toContain('@keyframes crfab-flip { to { transform: rotateY(360deg); } }');

	// Once, however many groups have the effect
	flipGroup();

	expect(substr_count(implode('', $view->css), '@keyframes crfab-flip'))->toBe(1);
});

test('names the keyframes a registered effect says it has', function () {
	registerFlip(['label' => 'Flip', 'keyframes' => 'site-flip']);

	expect(flipGroup())->toContain('--crfab-anim-name: site-flip;')
		// Which are the site's to bring
		->and(Craft::$app->getView()->css)->not->toHaveKey('crfab-animation-flip');
});

test('has the script direct a registered effect as it comes on Lite', function () {
	registerFlip();
	useEdition(Plugin::EDITION_LITE);

	// Whatever design the group has from Pro
	$html = flipGroup(['animationDuration' => 0.4, 'animationStrength' => 180, 'animationPause' => 9, 'animationRuns' => 2, 'animationStart' => 'idle', 'animationWait' => 30, 'animationStopOnUse' => true]);

	expect(scriptConfig($html)['attention'])->toBe([
		'target' => 'all',
		'duration' => 1_000,
		'pause' => 2_000,
		'runs' => 0,
		'start' => 'shown',
		'wait' => 0,
		'stopOnUse' => false,
	])
		->and($html)->toContain('--crfab-anim-name: crfab-flip;')
		// The speed and the strength are the designer's, which comes with Pro
		->not->toContain('--crfab-anim-duration')
		->not->toContain('--crfab-anim-strength')
		->and(Craft::$app->getView()->css)->toHaveKey('crfab-animation-flip');
});

test('has the script direct a registered effect by the group’s design on Pro', function () {
	registerFlip();

	$html = flipGroup(['animationDuration' => 0.4, 'animationStrength' => 180, 'animationPause' => 9, 'animationRuns' => 2, 'animationStart' => 'idle', 'animationWait' => 30, 'animationStopOnUse' => true]);

	expect(scriptConfig($html)['attention'])->toBe([
		'target' => 'all',
		'duration' => 400,
		'pause' => 9_000,
		'runs' => 2,
		'start' => 'idle',
		'wait' => 30,
		'stopOnUse' => true,
	])
		->and($html)->toContain('--crfab-anim-name: crfab-flip;')
		->toContain('--crfab-anim-duration: 400ms;')
		->toContain('--crfab-anim-strength: 1.8;');
});

test('has no animation for a group whose effect is no longer registered', function () {
	registerFlip();
	$group = createGroup(['appearance' => ['animation' => 'flip']]);

	// The module that registered it is gone
	Event::off(Animations::class, Animations::EVENT_REGISTER_ANIMATIONS);
	plugin()->set('animations', Animations::class);

	$stored = plugin()->getGroups()->getGroupById($group->id);
	$html = plugin()->getFrontend()->renderGroup($stored);

	// What the group stores is kept, for the day the effect is back
	expect($stored->getAppearance()->animation)->toBe('flip')
		->and($stored->getAppearance()->getAnimation())->toBeNull()
		->and($html)->not->toContain('--crfab-anim-name')
		->and(scriptConfig($html))->not->toHaveKey('attention');
});

test('leaves the CSS of a registered effect to the site that brings its own stylesheet', function () {
	registerFlip();
	plugin()->getSettings()->includeCss = false;

	expect(flipGroup())->toContain('--crfab-anim-name: crfab-flip;')
		->and(Craft::$app->getView()->css)->not->toHaveKey('crfab-animation-flip');
});

test('puts the CSS of a registered effect on the pages that have a group with it', function () {
	registerFlip();
	createGroup(['title' => 'Flipping', 'appearance' => ['animation' => 'flip'], 'rules' => ['uriMode' => 'include', 'uris' => 'blog/*']]);
	createGroup(['title' => 'Contact']);

	$blog = $this->get('/blog/post')->assertOk()->content;

	expect($blog)->toContain('@keyframes crfab-flip { to { transform: rotateY(360deg); } }')
		->toContain('--crfab-anim-name: crfab-flip;');

	forgetPage();

	expect($this->get('/')->assertOk()->content)->not->toContain('crfab-flip');
});

test('has the rule that plays the keyframes a group names in the stylesheet, ahead of the ones for its own effects', function () {
	$css = file_get_contents(dirname(FrontAsset::MOBILE_CSS) . '/app.css');
	$rule = '.crfab .crfab-button.is-moving{animation:var(--crfab-anim-name,none) var(--crfab-anim-duration,1s) ease-in-out both}';

	expect($css)->toContain($rule)
		// Ahead of them, so that a group with one of the plugin's own effects is theirs
		->and(strpos($css, $rule))->toBeLessThan(strpos($css, '.crfab--bounce .crfab-button.is-moving{'));
});
