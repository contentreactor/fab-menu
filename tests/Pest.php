<?php
declare(strict_types=1);

use ContentReactor\FabMenu\Events\RegisterAnimationsEvent;
use ContentReactor\FabMenu\migrations\Install;
use ContentReactor\FabMenu\Models\{
	Group,
	RequestContext,
	Settings,
};
use ContentReactor\FabMenu\Plugin;
use ContentReactor\FabMenu\Services\{
	Actions,
	Animations,
	Frontend,
	Groups,
	Icons,
	Visibility,
};
use ContentReactor\FabMenu\Tests\TestCase;
use craft\elements\User;
use craft\enums\CmsEdition;
use craft\models\UserGroup;
use craft\web\{
	CpScreenResponseBehavior,
	TemplateResponseBehavior,
};
use markhuot\craftpest\test\RefreshesDatabase;
use markhuot\craftpest\web\TestableResponse;
use yii\base\Event;

// Every test runs in a transaction, on a plugin that has nothing left over from the test before
uses(
	TestCase::class,
	RefreshesDatabase::class,
)
	->beforeEach(function (): void {
		resetPlugin();
	})
	->afterEach(function (): void {
		// Listeners a test put on the plugin's events would otherwise be there for the next one
		foreach ([
			Actions::class => [Actions::EVENT_REGISTER_ACTIONS],
			Animations::class => [Animations::EVENT_REGISTER_ANIMATIONS],
			Frontend::class => [Frontend::EVENT_AFTER_RENDER_GROUP],
			Groups::class => [
				Groups::EVENT_BEFORE_SAVE_GROUP,
				Groups::EVENT_AFTER_SAVE_GROUP,
				Groups::EVENT_BEFORE_DELETE_GROUP,
				Groups::EVENT_AFTER_DELETE_GROUP,
			],
			Icons::class => [Icons::EVENT_REGISTER_ICONS],
			Visibility::class => [Visibility::EVENT_DEFINE_VISIBILITY],
		] as $class => $events) {
			foreach ($events as $event) {
				Event::off($class, $event);
			}
		}
	})
	->in('unit', 'controllers');

/**
 * The installed plugin, as Craft loaded it.
 */
function plugin(): Plugin
{
	return Plugin::getInstance();
}

/**
 * Switches the plugin to an edition for the rest of the test. Only the plugin's instance changes, not the project
 * config, and the next test starts on the Pro edition again.
 */
function useEdition(string $edition): void
{
	plugin()->edition = $edition;
}

/**
 * Puts the plugin back to how a fresh install has it: no groups, default settings, nothing memoized.
 *
 * The tests share their database with the sandbox, whose groups are deleted here for the length of the test:
 * the delete is part of the test's transaction, and comes back with it.
 */
function resetPlugin(): void
{
	Craft::$app->getDb()->createCommand()->delete(Install::GROUPS)->execute();

	$plugin = plugin();
	$plugin->getSettings()->setAttributes((new Settings())->getAttributes(), false);

	foreach (['actions' => Actions::class, 'animations' => Animations::class, 'frontend' => Frontend::class, 'groups' => Groups::class, 'icons' => Icons::class, 'visibility' => Visibility::class] as $id => $class) {
		$plugin->set($id, $class);
	}

	forgetPage();
}

/**
 * Registers an effect the way a project's module would: a flip, with the CSS its keyframes are in.
 *
 * @param mixed $definition What to register it as, for tests of what that can and can't be
 * @param string|int $handle What to register it under
 */
function registerFlip(mixed $definition = null, string|int $handle = 'flip'): void
{
	Event::on(Animations::class, Animations::EVENT_REGISTER_ANIMATIONS, static function (RegisterAnimationsEvent $event) use ($definition, $handle): void {
		$event->animations[$handle] = $definition ?? [
			'label' => 'Flip',
			'css' => '@keyframes crfab-flip { to { transform: rotateY(360deg); } }',
		];
	});

	// What was collected before the handler was there is collected again
	plugin()->set('animations', Animations::class);
}

/**
 * Has Craft forget the page it rendered last, as it would for a request of its own.
 *
 * The tests' requests all go through one view, which remembers the scripts and asset bundles a page has so that
 * none is loaded twice: without this, only the first page of a run would get the plugin's script. Craft Pest also
 * hands each response the behaviors of the one before, and a response that already has the behavior of a control
 * panel screen is one Craft takes for set up, and leaves empty.
 */
function forgetPage(): void
{
	$view = Craft::$app->getView();
	$view->clear();
	$view->setRegisteredJsFiles([]);
	$view->setRegisteredAssetBundles([]);

	$response = Craft::$app->getResponse();
	$response->detachBehavior(CpScreenResponseBehavior::NAME);
	$response->detachBehavior(TemplateResponseBehavior::NAME);
}

/**
 * A group that isn't saved yet, with a phone button unless the test brings its own buttons.
 *
 * @param array<string, mixed> $config `name`, `enabled` and `siteId`, and `appearance`, `rules` and `buttons` as arrays
 */
function makeGroup(array $config = []): Group
{
	$group = new Group([
		'name' => $config['name'] ?? 'Contact',
		'enabled' => $config['enabled'] ?? true,
		'siteId' => $config['siteId'] ?? null,
	]);

	$group->getAppearance()->setAttributes($config['appearance'] ?? []);
	$group->getRules()->setAttributes($config['rules'] ?? []);
	$group->setButtons($config['buttons'] ?? [['type' => 'phone', 'value' => '+43 1 234 56 78', 'label' => 'Call us']]);

	return $group;
}

/**
 * Saves a group, failing the test if it can't be saved, and returns it the way the plugin loads it.
 *
 * @param array<string, mixed> $config See {@see makeGroup()}
 */
function createGroup(array $config = []): Group
{
	$group = makeGroup($config);
	$saved = plugin()->getGroups()->saveGroup($group);

	expect($saved)->toBeTrue(json_encode([
		$group->getErrors(),
		$group->getAppearance()->getErrors(),
		$group->getRules()->getErrors(),
		array_map(fn($button) => $button->getErrors(), $group->getButtons()),
	]));

	return plugin()->getGroups()->getGroupById($group->id);
}

/**
 * What a group's rules are checked against, for a guest on the homepage of the primary site unless told otherwise.
 *
 * @param string[] $userGroups The UIDs of the user groups the visitor is in
 */
function context(string $uri = '', bool $loggedIn = false, ?DateTime $now = null, ?int $siteId = null, array $userGroups = []): RequestContext
{
	return new RequestContext(
		siteId: $siteId ?? Craft::$app->getSites()->getPrimarySite()->id,
		uri: $uri,
		loggedIn: $loggedIn,
		now: $now ?? new DateTime(),
		userGroups: $userGroups,
	);
}

/**
 * Runs something on Craft's own Pro edition, the one that has user groups and permissions, and puts Craft back
 * on the edition it was on.
 */
function onCraftPro(callable $run): mixed
{
	$edition = Craft::$app->getEdition();
	Craft::$app->setEdition(CmsEdition::Pro);

	try {
		return $run();
	} finally {
		Craft::$app->setEdition($edition);
	}
}

/**
 * A user group, saved. Takes Craft's Pro edition, see {@see onCraftPro()}.
 */
function createUserGroup(string $name): UserGroup
{
	$group = new UserGroup(['name' => $name, 'handle' => lcfirst(str_replace(' ', '', ucwords($name)))]);

	expect(Craft::$app->getUserGroups()->saveGroup($group))->toBeTrue(json_encode($group->getErrors()));

	return $group;
}

/**
 * The admin Craft was installed with.
 *
 * Craft Pest's `actingAs()` asks for the wrong user class, so a user element only gets past it as a callable:
 * `actingAs(admin(...))`, or `actingAs(fn() => $user)` for any other user.
 */
function admin(): User
{
	return User::find()->admin()->one();
}

/**
 * Posts to a control panel action as the admin, asking for JSON, so responses come back as data rather than as redirects.
 *
 * @param array<string, mixed> $body
 */
function postCpAction(TestCase $test, string $action, array $body = []): TestableResponse
{
	forgetPage();

	// Craft only treats requests under the control panel URI as control panel requests
	return $test->actingAs(admin(...))
		->http('post', '/admin')
		->withCsrfToken()
		->setBody(['action' => $action, ...$body])
		->addHeader('Accept', 'application/json')
		->send();
}

/**
 * Opens a control panel page as the admin.
 */
function getCp(TestCase $test, string $uri): TestableResponse
{
	forgetPage();

	return $test->actingAs(admin(...))->get('/admin/' . ltrim($uri, '/'));
}

/**
 * @return array<string, mixed> What a response says, for the ones that answer in JSON
 */
function jsonOf(TestableResponse $response): array
{
	return $response->getJsonContent()->json();
}

/**
 * What the edit screen posts for a group: the fields of its three tabs and of its sidebar.
 *
 * @param array<string, mixed> $overrides Fields that differ from a plain group with one phone button. A button
 *   keyed `new1` starts from that phone button. Other buttons, and lists like the days, are taken as they are.
 * @return array<string, mixed>
 */
function groupPost(array $overrides = []): array
{
	$button = [
		'enabled' => '1',
		'type' => 'phone',
		'label' => 'Call us',
		'value' => '+43 1 234 56 78',
		'icon' => '',
		'backgroundColor' => '',
		'iconColor' => '',
	];

	$post = [
		'name' => 'Contact',
		'enabled' => '1',
		'siteId' => '',
		'appearance' => [
			'position' => 'bottom-right',
			'direction' => 'vertical',
			'offsetX' => '24',
			'offsetY' => '24',
			// The fields for mobile are posted whether or not they show, with the desktop place in them
			'mobileFollowsDesktop' => '1',
			'mobilePosition' => 'bottom-right',
			'mobileDirection' => 'vertical',
			'mobileOffsetX' => '24',
			'mobileOffsetY' => '24',
			'layout' => 'menu',
			'trigger' => 'click',
			'triggerLabel' => 'Contact us',
			'triggerIcon' => 'chat',
			'size' => 'medium',
			'shape' => 'circle',
			'labelMode' => 'hover',
			'animation' => 'none',
			// The designer's fields, as the screen of the Pro edition posts them
			'animationTarget' => 'all',
			'animationDuration' => '1',
			'animationStrength' => '100',
			'animationPause' => '2',
			'animationRuns' => '0',
			'animationStart' => 'shown',
			'animationWait' => '0',
			'animationStopOnUse' => '',
			// The control panel's color fields post their values without the #
			'backgroundColor' => '1d4ed8',
			'iconColor' => 'ffffff',
			'labelBackgroundColor' => '111827',
			'labelColor' => 'ffffff',
			'shadow' => '1',
			'zIndex' => '99999',
		],
		'rules' => [
			'devices' => 'all',
			'audience' => 'everyone',
			'uriMode' => 'all',
			'uris' => '',
			'startDate' => ['date' => '', 'time' => ''],
			'endDate' => ['date' => '', 'time' => ''],
			'scheduled' => '',
			'days' => ['1', '2', '3', '4', '5'],
			'timeFrom' => '09:00',
			'timeTo' => '17:00',
			'delay' => '0',
			'scrollPercent' => '0',
			'hideOnScrollBack' => '1',
		],
		'buttons' => ['new1' => $button],
	];

	foreach ($overrides as $name => $value) {
		if ($name === 'buttons' && is_array($value)) {
			$post['buttons'] = [];

			// In the order given, which is the order the screen posts them in
			foreach ($value as $key => $values) {
				$post['buttons'][$key] = $key === 'new1' ? [...$button, ...$values] : $values;
			}
		} elseif (in_array($name, ['appearance', 'rules'], true)) {
			$post[$name] = [...$post[$name], ...$value];
		} else {
			$post[$name] = $value;
		}
	}

	return $post;
}
