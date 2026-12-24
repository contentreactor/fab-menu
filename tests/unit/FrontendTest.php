<?php
declare(strict_types=1);

use ContentReactor\FabMenu\Events\RenderGroupEvent;
use ContentReactor\FabMenu\Services\Frontend;
use ContentReactor\FabMenu\Web\Assets\Front\FrontAsset;
use yii\base\Event;

/**
 * @return array<string, mixed> What a group tells the front end script, from its markup
 */
function clientConfig(string $html): array
{
	preg_match('/data-crfab-config=(["\'])(.*?)\1/s', $html, $match);

	return isset($match[2]) ? json_decode(html_entity_decode($match[2], ENT_QUOTES), true) : [];
}

function twoButtons(): array
{
	return [
		['type' => 'phone', 'value' => '+43 1 234 56 78', 'label' => 'Call us'],
		['type' => 'email', 'value' => 'hello@example.com', 'label' => 'Write to us'],
	];
}

test('renders a group as a labelled list of buttons', function () {
	$group = createGroup(['buttons' => twoButtons(), 'appearance' => ['triggerLabel' => 'Contact us']]);
	$html = plugin()->getFrontend()->renderGroup($group);

	expect($html)->toContain('id="crfab-' . $group->uid . '"')
		->and($html)->toContain('data-crfab="' . $group->uid . '"')
		// A menu, whose main button has the name, which the group doesn't repeat
		->and($html)->toContain('<span class="crfab-button__label">Contact us</span>')
		->and($html)->not->toContain('role="group"')
		->and($html)->not->toContain('aria-label=')
		->and($html)->toContain('<ul class="crfab__items" id="crfab-items-' . $group->uid . '">')
		->and(substr_count($html, '<li class="crfab__item">'))->toBe(2)
		->and($html)->toMatch('/<a class="crfab-button crfab-button--label-hover" href="tel:\+4312345678" data-crfab-type="phone">/')
		->and($html)->toContain('<span class="crfab-button__label">Call us</span>')
		->and($html)->toContain('href="mailto:hello@example.com"');
});

test('says where the group sits and how it looks', function () {
	$html = plugin()->getFrontend()->renderGroup(makeGroup([
		'buttons' => twoButtons(),
		'appearance' => [
			'position' => 'left',
			'direction' => 'horizontal',
			'labelMode' => 'always',
			'animation' => 'bounce',
			'size' => 'large',
			'shape' => 'square',
			'offsetX' => 10,
			'offsetY' => 40,
			'zIndex' => 500,
			'backgroundColor' => '#128c7e',
			'iconColor' => '#000000',
			'labelBackgroundColor' => '#ffffff',
			'labelColor' => '#111111',
		],
	]));

	expect($html)->toContain('class="crfab crfab--left crfab--menu crfab--horizontal crfab--labels-always crfab--bounce crfab--shadow crfab--shadow-medium"')
		->and($html)->toContain('--crfab-bg: #128c7e; --crfab-fg: #000000; --crfab-label-bg: #ffffff; --crfab-label-fg: #111111; --crfab-size: 68px; --crfab-radius: 0; --crfab-label-radius: 0; --crfab-shadow-color: #000000; --crfab-x: 10px; --crfab-y: 40px; --crfab-z: 500;')
		// Each button, the main one included, shows its label the way the group does
		->and(substr_count($html, 'crfab-button--label-always'))->toBe(3);
});

test('names the position in a class of the group', function (string $position) {
	$html = plugin()->getFrontend()->renderGroup(makeGroup(['appearance' => ['position' => $position]]));

	expect($html)->toContain('class="crfab crfab--' . $position . ' crfab--stack ');
})->with(['bottom-right', 'bottom', 'bottom-left', 'right', 'left', 'top-right', 'top', 'top-left']);

test('rounds the corners the way the shape says', function (string $shape, string $radius, string $labelRadius) {
	$html = plugin()->getFrontend()->renderGroup(makeGroup(['appearance' => ['shape' => $shape]]));

	expect($html)->toContain("--crfab-radius: $radius; --crfab-label-radius: $labelRadius;");
})->with([
	['circle', '50%', '6px'],
	['rounded', '28%', '6px'],
	['square', '0', '0'],
]);

test('leaves out what a group doesn’t have', function () {
	$html = plugin()->getFrontend()->renderGroup(makeGroup(['appearance' => ['shadow' => 'none']]));

	expect($html)->toContain('class="crfab crfab--bottom-right crfab--stack crfab--vertical crfab--labels-hover"')
		// Only what every group gets from the settings
		->and(clientConfig($html))->toBe(['skip' => 'Skip to: Contact', 'clear' => true])
		->and($html)->not->toMatch('/<div[^>]* hidden/');
});

test('tells the script nothing about a group that has nothing to tell', function () {
	plugin()->getSettings()->skipLink = false;
	plugin()->getSettings()->keepFocusVisible = false;

	expect(plugin()->getFrontend()->renderGroup(makeGroup()))->not->toContain('data-crfab-config');
});

test('puts a menu behind a main button that says what it opens', function () {
	$group = createGroup(['buttons' => twoButtons(), 'appearance' => ['triggerIcon' => 'headset', 'triggerLabel' => 'Contact us', 'trigger' => 'hover']]);
	$html = plugin()->getFrontend()->renderGroup($group);

	expect($html)->toContain('<button type="button" id="crfab-trigger-' . $group->uid . '" class="crfab-button crfab-trigger crfab-button--label-hover" aria-expanded="false" aria-controls="crfab-items-' . $group->uid . '">')
		->and($html)->toContain('<span class="crfab-button__icon crfab-trigger__open">' . plugin()->getIcons()->getSvg('headset'))
		->and($html)->toContain('<span class="crfab-button__icon crfab-trigger__close">' . plugin()->getIcons()->getSvg('close'))
		->and($html)->toContain('<span class="crfab-button__label">Contact us</span>')
		->and(clientConfig($html))->toBe(['trigger' => 'hover', 'skip' => 'Skip to: Contact', 'clear' => true]);
});

test('names a stack as a group, and leaves the name of a menu to its main button', function () {
	$frontend = plugin()->getFrontend();
	$stack = $frontend->renderGroup(makeGroup(['buttons' => twoButtons(), 'appearance' => ['layout' => 'stack', 'triggerLabel' => 'Contact us']]));
	$menu = $frontend->renderGroup(makeGroup(['buttons' => twoButtons(), 'appearance' => ['triggerLabel' => 'Contact us']]));

	// Read out once either way: for a stack as the group its buttons are in, for a menu as its main button
	expect($stack)->toMatch('/<div[^>]* role="group" aria-label="Contact us"/')
		->and($menu)->not->toContain('role="group"')
		->and($menu)->not->toContain('aria-label=')
		->and($menu)->toContain('<span class="crfab-button__label">Contact us</span>');
});

test('names a group that has no label of its own', function () {
	$frontend = plugin()->getFrontend();
	$menu = $frontend->renderGroup(makeGroup(['buttons' => twoButtons()]));
	$stack = $frontend->renderGroup(makeGroup(['buttons' => twoButtons(), 'appearance' => ['layout' => 'stack']]));
	// Nor a title, which the skip link would go by first
	$untitled = makeGroup(['title' => '', 'buttons' => twoButtons()]);

	expect($menu)->toContain('<span class="crfab-button__label">Quick actions</span>')
		->and($stack)->toContain('aria-label="Quick actions"')
		->and($frontend->getSkipLinkText($untitled))->toBe('Skip to: Quick actions');
});

test('shows every button of a group that isn’t a menu, without a main button', function (array $config) {
	$html = plugin()->getFrontend()->renderGroup(makeGroup($config));

	expect($html)->toContain('crfab--stack')
		->and($html)->not->toContain('crfab-trigger')
		->and(clientConfig($html))->not->toHaveKey('trigger');
})->with([
	'the stack layout' => [['buttons' => [
		['type' => 'phone', 'value' => '+43 1 234'],
		['type' => 'email', 'value' => 'hello@example.com'],
	], 'appearance' => ['layout' => 'stack']]],
	'a menu of one' => [['buttons' => [['type' => 'phone', 'value' => '+43 1 234']]]],
]);

test('renders links as links and page actions as buttons', function () {
	$html = plugin()->getFrontend()->renderGroup(makeGroup(['buttons' => [
		['type' => 'url', 'value' => 'https://example.com', 'options' => ['newTab' => true]],
		['type' => 'backToTop'],
		['type' => 'copy', 'value' => 'SUMMER24'],
	]]));

	expect($html)->toMatch('/<a class="crfab-button[^"]*" href="https:\/\/example\.com"[^>]* target="_blank"/')
		->and($html)->toMatch('/<a class="crfab-button[^"]*"[^>]* rel="noopener noreferrer"/')
		->and($html)->toMatch('/<button type="button" class="crfab-button[^"]*"[^>]* data-crfab-action="back-to-top"/')
		->and($html)->toMatch('/<button type="button" class="crfab-button[^"]*"[^>]* data-crfab-action="copy"/')
		->and($html)->toContain('data-crfab-value="SUMMER24"')
		->and($html)->toContain('data-crfab-feedback="Copied"');
});

test('leaves out buttons that can’t be shown', function () {
	$html = plugin()->getFrontend()->renderGroup(makeGroup(['buttons' => [
		['type' => 'phone', 'value' => '+43 1 234', 'label' => 'Shown'],
		['type' => 'phone', 'value' => '+43 1 235', 'label' => 'Disabled', 'enabled' => false],
		['type' => 'url', 'value' => 'javascript:alert(1)', 'label' => 'Script'],
		['type' => 'directions', 'value' => 'Somewhere', 'label' => 'Gone'],
	]]));

	expect(substr_count($html, 'crfab__item"'))->toBe(1)
		->and($html)->toContain('Shown')
		->and($html)->not->toContain('Disabled')
		->and($html)->not->toContain('javascript:')
		->and($html)->not->toContain('Gone');
});

test('renders nothing for a group with nothing to show', function () {
	expect(plugin()->getFrontend()->renderGroup(makeGroup(['buttons' => []])))->toBe('');
});

test('gives a button its own colors and icon', function () {
	$html = plugin()->getFrontend()->renderGroup(makeGroup(['buttons' => [
		['type' => 'whatsapp', 'value' => '+43 660 1234567', 'backgroundColor' => '#128c7e', 'iconColor' => '#fafafa', 'icon' => 'heart'],
		['type' => 'phone', 'value' => '+43 1 234'],
	]]));

	expect($html)->toContain('style="--crfab-bg: #128c7e; --crfab-fg: #fafafa;"')
		->and($html)->toContain('<span class="crfab-button__icon">' . plugin()->getIcons()->getSvg('heart'))
		->and(substr_count($html, 'style='))->toBe(2);
});

test('lets a button show its label its own way', function () {
	$html = plugin()->getFrontend()->renderGroup(makeGroup([
		'appearance' => ['labelMode' => 'never'],
		'buttons' => [
			['type' => 'phone', 'value' => '+43 1 234', 'label' => 'Call us', 'labelMode' => 'always'],
			['type' => 'email', 'value' => 'hello@example.com', 'label' => 'Write to us', 'labelMode' => 'hover'],
			['type' => 'backToTop', 'label' => 'Up'],
		],
	]));

	expect($html)->toMatch('/<a class="crfab-button crfab-button--label-always" href="tel:/')
		->and($html)->toMatch('/<a class="crfab-button crfab-button--label-hover" href="mailto:/')
		// A button without a way of its own goes by the group's, and so does the main button
		->and($html)->toMatch('/<button type="button" class="crfab-button crfab-button--label-never"[^>]* data-crfab-action="back-to-top"/')
		->and($html)->toContain('class="crfab-button crfab-trigger crfab-button--label-never"')
		// The group still says what it shows, for a site's own styles
		->and($html)->toContain('crfab--labels-never');
});

test('casts a shadow as large and in the color the group says, or none', function (string $shadow, ?string $class) {
	$html = plugin()->getFrontend()->renderGroup(makeGroup(['appearance' => ['shadow' => $shadow, 'shadowColor' => '#1E3A8A']]));

	if ($class === null) {
		expect($html)->not->toContain('crfab--shadow')
			->and($html)->not->toContain('--crfab-shadow-color');
	} else {
		expect($html)->toContain(" crfab--shadow $class\"")
			->and($html)->toContain('--crfab-shadow-color: #1e3a8a;');
	}
})->with([
	['none', null],
	['small', 'crfab--shadow-small'],
	['medium', 'crfab--shadow-medium'],
	['large', 'crfab--shadow-large'],
]);

test('draws an outline around the buttons, in the group’s color or a button’s own', function () {
	$frontend = plugin()->getFrontend();
	$plain = $frontend->renderGroup(makeGroup(['appearance' => ['outlineColor' => '#ff0000']]));
	$html = $frontend->renderGroup(makeGroup([
		'appearance' => ['outlineWidth' => 2, 'outlineColor' => '#ff0000'],
		'buttons' => [
			['type' => 'phone', 'value' => '+43 1 234', 'outlineColor' => '#00ff00'],
			['type' => 'backToTop'],
		],
	]));

	// A group without one leaves it to the stylesheet, which draws none
	expect($plain)->not->toContain('--crfab-outline')
		->and($html)->toContain('--crfab-outline-width: 2px; --crfab-outline-color: #ff0000;')
		->and($html)->toContain('style="--crfab-outline-color: #00ff00;"')
		->and(substr_count($html, '--crfab-outline-color'))->toBe(2);
});

test('escapes what editors type', function () {
	$html = plugin()->getFrontend()->renderGroup(makeGroup([
		'appearance' => ['triggerLabel' => '"><script>alert(1)</script>'],
		'buttons' => [
			['type' => 'url', 'value' => 'https://example.com/?q="><script>alert(2)</script>', 'label' => '<img src=x onerror=alert(3)>'],
			['type' => 'copy', 'value' => '"><script>alert(4)</script>', 'options' => ['feedback' => '<b>done</b>']],
		],
	]));

	expect($html)->not->toContain('<script>')
		->and($html)->not->toContain('<img')
		->and($html)->not->toContain('<b>')
		->and($html)->toContain('&lt;img src=x onerror=alert(3)&gt;');
});

test('tells the script what to wait for, and starts the group out hidden', function () {
	plugin()->getSettings()->trackClicks = true;
	plugin()->getSettings()->dataLayerEvent = 'cta_click';

	$html = plugin()->getFrontend()->renderGroup(makeGroup(['rules' => [
		'delay' => 5,
		'scrollPercent' => 40,
		'scheduled' => true,
		'days' => [1, 3, 5],
		'timeFrom' => '08:00',
		'timeTo' => '16:30',
	]]));

	expect($html)->toMatch('/<div[^>]* hidden>/')
		->and(clientConfig($html))->toBe([
			'delay' => 5,
			'scroll' => 40,
			'schedule' => [
				'days' => [1, 3, 5],
				'from' => '08:00',
				'to' => '16:30',
				// The hours are the site's, wherever the visitor is
				'timeZone' => Craft::$app->getTimeZone(),
			],
			'track' => 'cta_click',
			'skip' => 'Skip to: Contact',
			'clear' => true,
		]);
});

test('tells the script when a group stays once the visitor has scrolled far enough', function () {
	// What the rules say, without what every group gets from the settings
	plugin()->getSettings()->skipLink = false;
	plugin()->getSettings()->keepFocusVisible = false;
	$frontend = plugin()->getFrontend();
	$comesAndGoes = $frontend->getClientConfig(makeGroup(['rules' => ['scrollPercent' => 40]]));
	$stays = $frontend->getClientConfig(makeGroup(['rules' => ['scrollPercent' => 40, 'hideOnScrollBack' => false]]));
	$noDistance = $frontend->getClientConfig(makeGroup(['rules' => ['hideOnScrollBack' => false]]));

	// Going away again above the distance is what the script does when it isn't told otherwise
	expect($comesAndGoes)->toBe(['scroll' => 40])
		->and($stays)->toBe(['scroll' => 40, 'scrollOnce' => true])
		->and($noDistance)->toBe([]);
});

test('gives each group a skip link that says “Skip to:” and the group’s title', function () {
	$settings = plugin()->getSettings();
	$frontend = plugin()->getFrontend();
	$contact = makeGroup(['title' => 'Contact Buttons', 'buttons' => twoButtons(), 'appearance' => ['triggerLabel' => 'Contact us']]);
	$top = makeGroup(['title' => ' Back to top ', 'appearance' => ['layout' => 'stack']]);

	// The title the group has in the control panel, not the label of its main button
	expect($frontend->getClientConfig($contact))->toMatchArray(['skip' => 'Skip to: Contact Buttons'])
		->not->toHaveKey('skipTo')
		->and($frontend->getSkipLinkText($top))->toBe('Skip to: Back to top');

	// A group without a title goes by its main button's label
	$contact->title = '';

	expect($frontend->getSkipLinkText($contact))->toBe('Skip to: Contact us');

	// In the site's language, with the title as the site translates it, or as it is where the site doesn't
	$contact->title = 'Contact Buttons';
	$language = Craft::$app->language;
	Craft::$app->language = 'de';

	try {
		expect($frontend->getSkipLinkText($contact))->toBe('Direkt zu: Kontakt-Buttons')
			->and($frontend->getSkipLinkText($top))->toBe('Direkt zu: Back to top');
	} finally {
		Craft::$app->language = $language;
	}

	$settings->skipLink = false;

	expect($frontend->getClientConfig($contact))->not->toHaveKey('skip');
});

test('tells the script to keep the focus clear of a group, unless told not to', function () {
	$group = makeGroup();

	expect(plugin()->getFrontend()->getClientConfig($group))->toHaveKey('clear', true);

	plugin()->getSettings()->keepFocusVisible = false;

	expect(plugin()->getFrontend()->getClientConfig($group))->not->toHaveKey('clear');
});

test('marks groups for one kind of device', function (string $devices, string $class) {
	$html = plugin()->getFrontend()->renderGroup(makeGroup(['rules' => ['devices' => $devices]]));

	expect($html)->toContain($class);
})->with([
	['desktop', 'crfab--desktop-only'],
	['mobile', 'crfab--mobile-only'],
]);

test('renders the groups a page gets, and registers what they need', function () {
	createGroup(['title' => 'Everywhere']);
	createGroup(['title' => 'Contact only', 'rules' => ['uriMode' => 'include', 'uris' => 'contact']]);
	plugin()->getSettings()->mobileBreakpoint = 900;

	$view = Craft::$app->getView();
	$home = plugin()->getFrontend()->render(context());
	$contact = plugin()->getFrontend()->render(context('contact'));

	expect(substr_count($home, 'data-crfab='))->toBe(1)
		->and(substr_count($contact, 'data-crfab='))->toBe(2)
		->and($view->assetBundles)->toHaveKey(FrontAsset::class)
		->and(implode('', $view->css))->toContain('@media (max-width:899px){.crfab--desktop-only{display:none!important}}')
		->and(implode('', $view->css))->toContain('@media (min-width:900px){.crfab--mobile-only{display:none!important}}');
});

test('registers nothing for pages without groups', function () {
	createGroup(['rules' => ['uriMode' => 'include', 'uris' => 'contact']]);
	$view = Craft::$app->getView();
	$before = count($view->assetBundles);

	expect(plugin()->getFrontend()->render(context('about')))->toBe('')
		->and(count($view->assetBundles))->toBe($before)
		->and($view->assetBundles)->not->toHaveKey(FrontAsset::class);
});

test('adds the groups to front end pages before the end of the body', function () {
	createGroup(['buttons' => twoButtons()]);

	$response = $this->get('/')->assertOk();
	$html = $response->content;

	expect(substr_count($html, 'data-crfab='))->toBe(1)
		->and(strpos($html, 'data-crfab='))->toBeGreaterThan(strpos($html, '</main>'))
		->and(strpos($html, 'data-crfab='))->toBeLessThan(strpos($html, '</body>'))
		->and($html)->toMatch('/<link[^>]+css\/app\.css[^>]*>/')
		->and($html)->toMatch('/<script[^>]+js\/app\.js[^>]* defer><\/script>/')
		->and($html)->toContain('.crfab--desktop-only{display:none!important}');
});

test('goes by the page’s URI', function () {
	createGroup(['rules' => ['uriMode' => 'include', 'uris' => 'blog/*']]);

	$this->get('/blog/post')->assertOk()->assertSee('data-crfab=');
	$this->get('/contact')->assertOk()->assertDontSee('data-crfab=');
	$this->get('/')->assertOk()->assertDontSee('data-crfab=');
});

test('tells guests from logged-in visitors on the page', function () {
	createGroup(['rules' => ['audience' => 'loggedIn']]);

	$this->get('/')->assertOk()->assertDontSee('data-crfab=');
	$this->actingAs(admin(...))->get('/')->assertOk()->assertSee('data-crfab=');
});

test('adds nothing to pages without groups', function () {
	$html = $this->get('/')->assertOk()->content;

	expect($html)->not->toContain('crfab')
		->and($html)->not->toContain('js/app.js');
});

test('doesn’t add the groups a second time to a template that prints them itself', function () {
	createGroup();

	$html = $this->get('/manual')->assertOk()->content;

	expect(substr_count($html, 'data-crfab='))->toBe(1)
		->and(strpos($html, 'data-crfab='))->toBeGreaterThan(strpos($html, '<div id="manual">'))
		->and(strpos($html, 'data-crfab='))->toBeLessThan(strpos($html, '</main>'));
});

test('leaves the placing to templates when told to', function () {
	createGroup();
	plugin()->getSettings()->autoInject = false;

	$this->get('/')->assertOk()->assertDontSee('data-crfab=');
	$this->get('/manual')->assertOk()->assertSee('data-crfab=');
});

test('leaves the styling to the site when told to', function () {
	createGroup();
	plugin()->getSettings()->includeCss = false;

	$html = $this->get('/')->assertOk()->content;

	expect($html)->toContain('data-crfab=')
		->and($html)->not->toMatch('/<link[^>]+css\/app\.css/')
		->and($html)->toMatch('/<script[^>]+js\/app\.js/')
		// Which devices a group is for is a rule, not a look, so that part stays
		->and($html)->toContain('.crfab--desktop-only{display:none!important}');
});

test('gives the page what the skip links and the room at the bottom need, with or without the stylesheet', function (bool $includeCss) {
	plugin()->getSettings()->includeCss = $includeCss;
	createGroup();

	$html = $this->get('/')->assertOk()->content;

	// Out of sight until it has the focus, whoever styles it
	expect($html)->toContain('.crfab-skip{position:fixed;top:12px;left:12px;z-index:2147483647}')
		->and($html)->toContain('.crfab-skip:not(:focus){')
		->and($html)->toContain('html.crfab-clear{scroll-padding-bottom:var(--crfab-scroll-padding,var(--crfab-clearance))}');
})->with(['with the stylesheet' => true, 'without it' => false]);

test('leaves out what the skip links and the room at the bottom need when they are off', function () {
	plugin()->getSettings()->skipLink = false;
	plugin()->getSettings()->keepFocusVisible = false;
	createGroup();

	$html = $this->get('/')->assertOk()->content;

	expect($html)->toContain('data-crfab=')
		->not->toContain('.crfab-skip')
		->not->toContain('crfab-clear');
});

test('stays out of the control panel', function () {
	createGroup();

	getCp($this, 'dashboard')->assertOk()->assertDontSee('data-crfab=');
});

test('lets other plugins change a group’s markup', function () {
	Event::on(Frontend::class, Frontend::EVENT_AFTER_RENDER_GROUP, function (RenderGroupEvent $event): void {
		$event->html = str_replace('<div', '<div data-campaign="' . $event->group->title . '"', $event->html);
	});

	expect(plugin()->getFrontend()->renderGroup(makeGroup(['title' => 'Summer'])))->toContain('<div data-campaign="Summer" id="crfab-');
});

test('uses a project’s own template for the markup when it has one', function () {
	// A templates folder of the test's own, as the view remembers where it found a template for the rest of the run
	$original = Craft::getAlias('@templates');
	$templates = Craft::$app->getPath()->getTempPath() . '/crfab-templates-' . uniqid();
	mkdir("$templates/_fab-menu", 0o777, true);
	file_put_contents("$templates/_fab-menu/group.twig", '<nav{{ attr(attributes) }}>{% for item in buttons %}[{{ item.label }}|{{ item.tag }}]{% endfor %}{{ trigger ? trigger.label }}</nav>');
	Craft::setAlias('@templates', $templates);

	try {
		$html = plugin()->getFrontend()->renderGroup(makeGroup(['buttons' => twoButtons(), 'appearance' => ['triggerLabel' => 'Contact']]));
	} finally {
		Craft::setAlias('@templates', $original);
		unlink("$templates/_fab-menu/group.twig");
		rmdir("$templates/_fab-menu");
		rmdir($templates);
	}

	expect($html)->toStartWith('<nav id="crfab-')
		->and($html)->toContain('[Call us|a][Write to us|a]Contact</nav>')
		// The plugin's own markup is back once the project's is out of the way
		->and(plugin()->getFrontend()->renderGroup(makeGroup()))->toStartWith('<div id="crfab-');
});
