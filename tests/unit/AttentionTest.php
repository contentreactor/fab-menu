<?php
declare(strict_types=1);

use ContentReactor\FabMenu\Models\{
	Animation,
	Appearance,
};
use ContentReactor\FabMenu\Plugin;
use ContentReactor\FabMenu\Web\Assets\Front\FrontAsset;

/**
 * @return array<string, mixed> An animation with a design of its own: every setting away from where it starts
 */
function designed(array $overrides = []): array
{
	return [
		'animation' => 'tada',
		'animationTarget' => 'sequence',
		'animationDuration' => 0.8,
		'animationStrength' => 150,
		'animationPause' => 4.5,
		'animationRuns' => 3,
		'animationStart' => 'idle',
		'animationWait' => 10,
		'animationStopOnUse' => true,
		...$overrides,
	];
}

/**
 * @return array<string, mixed> What a group's markup tells the script
 */
function configOf(string $html): array
{
	preg_match('/data-crfab-config=(["\'])(.*?)\1/s', $html, $match);

	return isset($match[2]) ? json_decode(html_entity_decode($match[2], ENT_QUOTES), true) : [];
}

/**
 * @return string[] The classes of the group in some markup
 */
function classesOf(string $html): array
{
	preg_match('/<div[^>]*class="(crfab [^"]*)"/', $html, $match);

	return explode(' ', $match[1] ?? '');
}

test('has three effects on Lite, and five more on Pro', function () {
	$effects = plugin()->getAnimations()->getAllAnimations();
	$lite = array_filter($effects, static fn(Animation $effect) => !$effect->pro);
	$pro = array_filter($effects, static fn(Animation $effect) => $effect->pro);

	expect(array_keys($lite))->toBe(['pulse', 'bounce', 'wiggle'])
		->and(array_keys($pro))->toBe(['shake', 'swing', 'tada', 'heartbeat', 'rubberband']);

	foreach ($effects as $handle => $effect) {
		expect($effect->handle)->toBe($handle)
			->and($effect->label)->not->toBe('')
			// Their keyframes are the stylesheet's
			->and($effect->isRegistered())->toBeFalse();
	}
});

test('has an animation that is left to itself until it is given a design', function () {
	$appearance = new Appearance();

	expect($appearance->getAnimation())->toBeNull()
		->and($appearance->animationTarget)->toBe('all')
		->and($appearance->animationDuration)->toBe(1.0)
		->and($appearance->animationStrength)->toBe(100)
		->and($appearance->animationPause)->toBe(2.0)
		->and($appearance->animationRuns)->toBe(0)
		->and($appearance->animationStart)->toBe('shown')
		->and($appearance->animationWait)->toBe(0)
		->and($appearance->animationStopOnUse)->toBeFalse()
		->and($appearance->hasProAnimation())->toBeFalse()
		->and($appearance->validate())->toBeTrue();
});

test('takes a design', function () {
	$appearance = new Appearance();
	$appearance->setAttributes(designed());

	expect($appearance->validate())->toBeTrue()
		->and($appearance->getAnimation()?->handle)->toBe('tada')
		->and($appearance->getAnimationTarget()->value)->toBe('sequence')
		->and($appearance->getAnimationStart()->value)->toBe('idle')
		->and($appearance->animationDuration)->toBe(0.8)
		->and($appearance->animationPause)->toBe(4.5);
});

test('reads a design the way a form posts it', function () {
	$appearance = new Appearance();
	$appearance->setAttributes([
		'animation' => 'shake',
		'animationDuration' => '1.5',
		'animationStrength' => '75',
		'animationPause' => '0',
		'animationRuns' => '4',
		'animationWait' => '30',
		'animationStopOnUse' => '1',
	]);

	expect($appearance->validate())->toBeTrue()
		->and($appearance->animationDuration)->toBe(1.5)
		->and($appearance->animationStrength)->toBe(75)
		->and($appearance->animationPause)->toBe(0.0)
		->and($appearance->animationRuns)->toBe(4)
		->and($appearance->animationWait)->toBe(30)
		->and($appearance->animationStopOnUse)->toBeTrue();
});

test('doesn’t take a design that is out of bounds', function (string $attribute, mixed $value) {
	$appearance = new Appearance();
	$appearance->setAttributes(designed([$attribute => $value]));

	expect($appearance->validate())->toBeFalse()
		->and($appearance->hasErrors($attribute))->toBeTrue();
})->with([
	['animation', 'spin'],
	['animationTarget', 'last'],
	['animationStart', 'never'],
	['animationDuration', 0.1],
	['animationDuration', 5.5],
	['animationDuration', ''],
	['animationStrength', 20],
	['animationStrength', 250],
	['animationPause', -1],
	['animationPause', 61],
	['animationRuns', -1],
	['animationRuns', 51],
	['animationWait', -5],
	['animationWait', 601],
]);

test('falls back to every button and to the moment the group is on the screen for a design it can’t read', function () {
	$appearance = new Appearance();
	$appearance->animationTarget = 'last';
	$appearance->animationStart = 'never';

	expect($appearance->getAnimationTarget()->value)->toBe('all')
		->and($appearance->getAnimationStart()->value)->toBe('shown');
});

test('knows an animation that is more than Lite plays', function (array $attributes, bool $pro) {
	$appearance = new Appearance();
	$appearance->setAttributes($attributes);

	expect($appearance->hasProAnimation())->toBe($pro);
})->with([
	'no animation' => [[], false],
	'an effect of Lite, as it comes' => [['animation' => 'bounce'], false],
	'an effect of Pro' => [['animation' => 'heartbeat'], true],
	'an effect of Lite at another speed' => [['animation' => 'bounce', 'animationDuration' => 0.5], true],
	'an effect of Lite that stops' => [['animation' => 'pulse', 'animationRuns' => 3], true],
	'an effect of Lite that waits' => [['animation' => 'wiggle', 'animationStart' => 'idle'], true],
	'a design without an effect' => [['animation' => 'none', 'animationRuns' => 3], false],
]);

test('tells the script about the design on Pro', function () {
	$html = plugin()->getFrontend()->renderGroup(makeGroup(['appearance' => designed()]));

	expect(configOf($html)['attention'])->toBe([
		'target' => 'sequence',
		'duration' => 800,
		'pause' => 4_500,
		'runs' => 3,
		'start' => 'idle',
		'wait' => 10,
		'stopOnUse' => true,
	])
		->and(classesOf($html))->toContain('crfab--tada')
		->and($html)->toContain('--crfab-anim-duration: 800ms;')
		->toContain('--crfab-anim-strength: 1.5;');
});

test('directs an effect as it comes too on Pro, at the pace the stylesheet has for it', function () {
	$html = plugin()->getFrontend()->renderGroup(makeGroup(['appearance' => ['animation' => 'pulse']]));

	expect(configOf($html)['attention'])->toBe([
		'target' => 'all',
		'duration' => 1_000,
		'pause' => 2_000,
		'runs' => 0,
		'start' => 'shown',
		'wait' => 0,
		'stopOnUse' => false,
	])
		->and($html)->toContain('--crfab-anim-duration: 1000ms;')
		->toContain('--crfab-anim-strength: 1;');
});

test('has nothing for the script, and nothing in the markup, for a group without an animation', function () {
	$html = plugin()->getFrontend()->renderGroup(makeGroup(['appearance' => designed(['animation' => 'none'])]));

	expect(configOf($html))->not->toHaveKey('attention')
		->and($html)->not->toContain('--crfab-anim-')
		->and(implode(' ', classesOf($html)))->not->toContain('tada');
});

test('plays its three effects as they come on Lite, whatever design a group has from Pro', function () {
	useEdition(Plugin::EDITION_LITE);

	$html = plugin()->getFrontend()->renderGroup(makeGroup(['appearance' => designed(['animation' => 'bounce'])]));

	// Left to the stylesheet: nothing for the script, and no speed or strength of its own
	expect(classesOf($html))->toContain('crfab--bounce')
		->and(configOf($html))->not->toHaveKey('attention')
		->and($html)->not->toContain('--crfab-anim-');
});

test('plays none of the effects that come with Pro on Lite', function (string $effect) {
	$group = makeGroup(['appearance' => designed(['animation' => $effect])]);
	$class = "crfab--$effect";

	expect(classesOf(plugin()->getFrontend()->renderGroup($group)))->toContain($class);

	useEdition(Plugin::EDITION_LITE);
	$html = plugin()->getFrontend()->renderGroup($group);

	expect(classesOf($html))->not->toContain($class)
		->and(configOf($html))->not->toHaveKey('attention')
		// And the group has them still, for the day the site is on Pro
		->and($group->getAppearance()->animation)->toBe($effect)
		->and($group->getAppearance()->getAnimationInForce())->toBeNull();
})->with(['shake', 'swing', 'tada', 'heartbeat', 'rubberband']);

test('keeps a design in the database on Lite, and plays it again on Pro', function () {
	$group = createGroup(['appearance' => designed()]);

	useEdition(Plugin::EDITION_LITE);
	$stored = plugin()->getGroups()->getGroupById($group->id);

	expect($stored->getAppearance()->animation)->toBe('tada')
		->and($stored->getAppearance()->animationRuns)->toBe(3)
		->and($stored->getAppearance()->getAnimationDesign())->toBeNull();

	useEdition(Plugin::EDITION_PRO);

	expect(plugin()->getGroups()->getGroupById($group->id)->getAppearance()->getAnimationDesign())->toMatchArray(['runs' => 3, 'start' => 'idle']);
});

test('has a run and a loop of every effect in the stylesheet', function () {
	$css = file_get_contents(dirname(FrontAsset::MOBILE_CSS) . '/app.css');

	foreach (array_keys(plugin()->getAnimations()->getAllAnimations()) as $effect) {
		expect($css)->toContain("@keyframes crfab-$effect{")
			->toContain("@keyframes crfab-$effect-loop{")
			// Left to itself, and when the script asks for a run
			->toMatch("/\\.crfab--$effect \\.crfab-button(::after)?\\{animation:crfab-$effect-loop 3s/")
			->toMatch("/\\.crfab--$effect \\.crfab-button\\.is-moving(::after)?\\{animation:crfab-$effect var\\(--crfab-anim-duration,1s\\)/");
	}

	// The script takes over with one class, and nothing moves for those who asked for less motion
	expect($css)->toContain('.crfab--directed .crfab-button{animation:none}')
		->toContain('var(--crfab-anim-strength,1)')
		->toContain('@media (prefers-reduced-motion:reduce){.crfab,.crfab *{animation:none!important');
});
