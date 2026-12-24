<?php
declare(strict_types=1);

use ContentReactor\FabMenu\Models\Appearance;
use ContentReactor\FabMenu\Web\Assets\Front\FrontAsset;

/**
 * @return array<string, mixed> The appearance of a group that sits in the bottom left corner on desktop, and runs
 *   along the bottom on mobile
 */
function ownMobilePlace(array $overrides = []): array
{
	return [
		'position' => 'bottom-left',
		'direction' => 'vertical',
		'offsetX' => 32,
		'offsetY' => 40,
		'mobileFollowsDesktop' => false,
		'mobilePosition' => 'bottom',
		'mobileDirection' => 'horizontal',
		'mobileOffsetX' => 8,
		'mobileOffsetY' => 12,
		...$overrides,
	];
}

/**
 * @return string[] The classes of the group in some markup
 */
function groupClasses(string $html): array
{
	preg_match('/<div[^>]*class="(crfab [^"]*)"/', $html, $match);

	return explode(' ', $match[1] ?? '');
}

test('sits on mobile where it sits on desktop unless told otherwise', function () {
	$appearance = new Appearance();

	expect($appearance->mobileFollowsDesktop)->toBeTrue()
		->and($appearance->hasMobilePlacement())->toBeFalse();
});

test('has a place of its own on mobile once it is told not to follow desktop', function () {
	$appearance = new Appearance();
	$appearance->setAttributes(ownMobilePlace());

	expect($appearance->validate())->toBeTrue()
		->and($appearance->hasMobilePlacement())->toBeTrue()
		->and($appearance->getMobilePosition()->value)->toBe('bottom')
		->and($appearance->getMobileDirection()->value)->toBe('horizontal');
});

test('counts a mobile place that is the desktop one as following desktop', function (array $difference) {
	$same = ['mobilePosition' => 'bottom-left', 'mobileDirection' => 'vertical', 'mobileOffsetX' => 32, 'mobileOffsetY' => 40];
	$appearance = new Appearance();
	$appearance->setAttributes(ownMobilePlace($same));

	expect($appearance->hasMobilePlacement())->toBeFalse();

	// Any one of the four makes it a place of its own
	$appearance->setAttributes($difference);

	expect($appearance->hasMobilePlacement())->toBeTrue();
})->with([
	[['mobilePosition' => 'top']],
	[['mobileDirection' => 'horizontal']],
	[['mobileOffsetX' => 0]],
	[['mobileOffsetY' => 0]],
]);

test('checks the place on mobile the way it checks the one on desktop', function (string $attribute, mixed $value) {
	$appearance = new Appearance();
	$appearance->setAttributes(ownMobilePlace([$attribute => $value]));

	expect($appearance->validate())->toBeFalse()
		->and($appearance->hasErrors($attribute))->toBeTrue();
})->with([
	['mobilePosition', 'middle-left'],
	['mobileDirection', 'diagonal'],
	['mobileOffsetX', -1],
	['mobileOffsetY', 1_001],
]);

test('falls back to the bottom right corner and a column for a place on mobile it can’t read', function () {
	$appearance = new Appearance();
	$appearance->mobilePosition = 'middle-left';
	$appearance->mobileDirection = 'diagonal';

	expect($appearance->getMobilePosition()->value)->toBe('bottom-right')
		->and($appearance->getMobileDirection()->value)->toBe('vertical');
});

test('is one place per screen for a preview', function () {
	$appearance = new Appearance();
	$appearance->setAttributes(ownMobilePlace());

	$desktop = $appearance->forScreen(false);
	$mobile = $appearance->forScreen(true);

	expect($desktop)->not->toBe($appearance)
		->and($desktop->hasMobilePlacement())->toBeFalse()
		->and([$desktop->position, $desktop->direction, $desktop->offsetX, $desktop->offsetY])->toBe(['bottom-left', 'vertical', 32, 40])
		->and($mobile->hasMobilePlacement())->toBeFalse()
		->and([$mobile->position, $mobile->direction, $mobile->offsetX, $mobile->offsetY])->toBe(['bottom', 'horizontal', 8, 12])
		// And the group's own appearance is as it was
		->and($appearance->position)->toBe('bottom-left')
		->and($appearance->hasMobilePlacement())->toBeTrue();
});

test('is the desktop place on a mobile screen for a group that follows desktop', function () {
	$appearance = new Appearance();
	$appearance->setAttributes(ownMobilePlace(['mobileFollowsDesktop' => true]));

	expect($appearance->forScreen(true)->position)->toBe('bottom-left')
		->and($appearance->forScreen(true)->direction)->toBe('vertical');
});

test('says where a group sits once, in plain classes, when mobile follows desktop', function () {
	$html = plugin()->getFrontend()->renderGroup(makeGroup(['appearance' => ownMobilePlace(['mobileFollowsDesktop' => true])]));

	expect(groupClasses($html))->toContain('crfab--bottom-left', 'crfab--vertical')
		->and($html)->not->toContain('crfab--d-')
		->not->toContain('crfab--m-')
		->not->toContain('--crfab-mx')
		->and(Craft::$app->getView()->css)->not->toHaveKey('crfab-mobile');
});

test('says where a group sits twice, once per kind of screen, when it has a place of its own on mobile', function () {
	$html = plugin()->getFrontend()->renderGroup(makeGroup(['appearance' => ownMobilePlace()]));
	$classes = groupClasses($html);

	expect($classes)->toContain('crfab--d-bottom-left', 'crfab--d-vertical', 'crfab--m-bottom', 'crfab--m-horizontal')
		// Not in the plain classes, which hold on every screen
		->not->toContain('crfab--bottom-left')
		->not->toContain('crfab--bottom')
		->not->toContain('crfab--vertical')
		->not->toContain('crfab--horizontal')
		// The rest of what the group is stays as it is
		->toContain('crfab', 'crfab--stack', 'crfab--labels-hover')
		->and($html)->toContain('--crfab-x: 32px;')
		->toContain('--crfab-y: 40px;')
		->toContain('--crfab-mx: 8px;')
		->toContain('--crfab-my: 12px;');
});

test('gives the page the rules that tell the screens apart, at the breakpoint from the settings', function () {
	plugin()->getSettings()->mobileBreakpoint = 900;
	$view = Craft::$app->getView();

	plugin()->getFrontend()->renderGroup(makeGroup(['appearance' => ownMobilePlace()]));
	plugin()->getFrontend()->renderGroup(makeGroup(['title' => 'Another', 'appearance' => ownMobilePlace(['mobilePosition' => 'top'])]));

	$css = implode('', $view->css);

	expect($view->css)->toHaveKey('crfab-mobile')
		->and(substr_count($css, '@media (min-width:900px)'))->toBe(1)
		->and(substr_count($css, '@media (max-width:899px)'))->toBe(1)
		->and($css)->toContain('.crfab--d-bottom-left')
		->toContain('.crfab--m-bottom')
		// With the distances a group has for mobile, and the ones it has for desktop where it has none
		->toContain('var(--crfab-mx,var(--crfab-x))')
		->toContain('var(--crfab-my,var(--crfab-y))')
		// And none of what stands in for the breakpoint in the file
		->not->toContain('111111px')
		->not->toContain('111110px');
});

test('has the rules for both sets of classes in the file it reads them from', function () {
	$css = file_get_contents(FrontAsset::MOBILE_CSS);

	expect($css)->toContain('@media (min-width:111111px)')
		->toContain('@media (max-width:111110px)');

	// Every position and both directions, for each kind of screen
	foreach (['d', 'm'] as $screen) {
		foreach ([...ContentReactor\FabMenu\Enums\Position::values(), 'horizontal'] as $class) {
			expect($css)->toContain(".crfab--$screen-$class");
		}
	}

	expect($css)->not->toMatch('/\.crfab--(bottom|top|left|right|horizontal|vertical)\b/');
});

test('puts those rules on a page that has such a group, and on no other', function () {
	createGroup(['title' => 'Tools', 'appearance' => ownMobilePlace(), 'rules' => ['uriMode' => 'include', 'uris' => 'blog/*']]);
	createGroup(['title' => 'Contact']);

	$blog = $this->get('/blog/post')->assertOk()->content;

	expect(substr_count($blog, 'data-crfab='))->toBe(2)
		->and($blog)->toContain('crfab--m-bottom')
		->toContain('@media (min-width:768px){.crfab--d-')
		->toContain('@media (max-width:767px){.crfab--m-');

	forgetPage();
	$home = $this->get('/')->assertOk()->content;

	expect(substr_count($home, 'data-crfab='))->toBe(1)
		->and($home)->not->toContain('crfab--m-')
		->not->toContain('crfab--d-');
});

test('gets those rules from a template that prints the group itself', function () {
	$group = createGroup(['appearance' => ownMobilePlace()]);

	Craft::$app->getView()->renderString('{{ craft.fabMenu.renderGroup(id) }}', ['id' => $group->id]);

	expect(Craft::$app->getView()->css)->toHaveKey('crfab-mobile');
});

test('leaves those rules to the site that brings its own stylesheet', function () {
	plugin()->getSettings()->includeCss = false;

	$html = plugin()->getFrontend()->renderGroup(makeGroup(['appearance' => ownMobilePlace()]));

	// The classes are there for that stylesheet to go by
	expect(groupClasses($html))->toContain('crfab--d-bottom-left', 'crfab--m-bottom')
		->and(Craft::$app->getView()->css)->not->toHaveKey('crfab-mobile');
});
