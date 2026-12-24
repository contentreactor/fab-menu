<?php
declare(strict_types=1);

use ContentReactor\FabMenu\Elements\Group;
use ContentReactor\FabMenu\Events\GroupVisibilityEvent;
use ContentReactor\FabMenu\Models\RequestContext;
use ContentReactor\FabMenu\Services\Visibility;
use markhuot\craftpest\factories\User as UserFactory;
use yii\base\Event;

function visible(Group $group, mixed ...$context): bool
{
	return plugin()->getVisibility()->isVisible($group, context(...$context));
}

test('shows a group with default rules on every page', function (string $uri) {
	expect(visible(makeGroup(), uri: $uri))->toBeTrue();
})->with(['', 'contact', 'blog/2026/a-post']);

test('hides disabled groups', function () {
	expect(visible(makeGroup(['enabled' => false])))->toBeFalse();
});

test('hides groups with nothing to show', function (array $buttons) {
	expect(visible(makeGroup(['buttons' => $buttons])))->toBeFalse();
})->with([
	'no buttons' => [[]],
	'only disabled buttons' => [[['type' => 'phone', 'value' => '+43 1 234', 'enabled' => false]]],
	'only buttons with nowhere to go' => [[['type' => 'url', 'value' => '']]],
	'only buttons of actions that are gone' => [[['type' => 'directions', 'value' => 'Somewhere']]],
]);

test('shows a group for one site on that site only', function () {
	$site = Craft::$app->getSites()->getPrimarySite();
	$group = makeGroup(['siteTargeting' => ['allSites' => false, 'sites' => [$site->uid]]]);

	expect(visible($group, siteId: $site->id))->toBeTrue()
		->and(visible($group, siteId: $site->id + 1_000))->toBeFalse()
		->and(visible(makeGroup(), siteId: $site->id + 1_000))->toBeTrue();
});

test('hides a group that is switched off for its site', function () {
	$group = makeGroup();
	$group->setEnabledForSite(false);

	expect(visible($group))->toBeFalse();
});

test('tells guests from logged-in visitors', function (string $audience, bool $guest, bool $loggedIn) {
	$group = makeGroup(['rules' => ['audience' => $audience]]);

	expect(visible($group, loggedIn: false))->toBe($guest)
		->and(visible($group, loggedIn: true))->toBe($loggedIn);
})->with([
	['everyone', true, true],
	['guests', true, false],
	['loggedIn', false, true],
]);

test('shows a group to the members of its user groups only', function () {
	$sales = '0f5d2c1e-7a3b-4c9d-8e1f-2a3b4c5d6e7f';
	$support = '9a8b7c6d-5e4f-4a3b-9c2d-1e0f9a8b7c6d';
	$press = '4b3a2c1d-0e9f-4d8c-a7b6-5c4d3e2f1a0b';
	$group = makeGroup(['rules' => ['audience' => 'loggedIn', 'userGroups' => [$sales, $support]]]);

	expect(visible($group, loggedIn: true, userGroups: [$sales]))->toBeTrue()
		->and(visible($group, loggedIn: true, userGroups: [$press, $support]))->toBeTrue()
		// Logged in is not enough any more, admins included: it is membership that counts
		->and(visible($group, loggedIn: true))->toBeFalse()
		->and(visible($group, loggedIn: true, userGroups: [$press]))->toBeFalse()
		->and(visible($group))->toBeFalse();
});

test('only goes by user groups for logged-in visitors', function (string $audience, bool $guest, bool $member, bool $other) {
	$sales = '0f5d2c1e-7a3b-4c9d-8e1f-2a3b4c5d6e7f';
	$group = makeGroup(['rules' => ['audience' => $audience, 'userGroups' => [$sales]]]);

	// The user groups stay with the group while its audience is another, and count for nothing until it's back
	expect(visible($group))->toBe($guest)
		->and(visible($group, loggedIn: true, userGroups: [$sales]))->toBe($member)
		->and(visible($group, loggedIn: true))->toBe($other);
})->with([
	['everyone', true, true, true],
	['guests', true, false, false],
	['loggedIn', false, true, false],
]);

test('shows a group to nobody when the user groups it was for are gone', function () {
	$group = makeGroup(['rules' => ['audience' => 'loggedIn', 'userGroups' => ['0f5d2c1e-7a3b-4c9d-8e1f-2a3b4c5d6e7f']]]);

	// Narrower rather than wider: what was for a few doesn't end up in front of every user
	expect(visible($group, loggedIn: true, userGroups: ['9a8b7c6d-5e4f-4a3b-9c2d-1e0f9a8b7c6d']))->toBeFalse();
});

test('reads the visitor’s user groups from the request', function () {
	onCraftPro(function () {
		$members = createUserGroup('Members');
		createUserGroup('Press');
		$user = UserFactory::factory()->create();
		Craft::$app->getUsers()->assignUserToGroups($user->id, [$members->id]);

		$guest = RequestContext::current();

		$this->actingAs(fn() => Craft::$app->getUsers()->getUserById($user->id));
		$member = RequestContext::current();

		expect($guest->loggedIn)->toBeFalse()
			->and($guest->userGroups)->toBe([])
			->and($member->loggedIn)->toBeTrue()
			->and($member->userGroups)->toBe([$members->uid]);
	});
});

test('shows a group on the listed pages only', function (string $uri, bool $shown) {
	$group = makeGroup(['rules' => ['uriMode' => 'include', 'uris' => "contact\nblog/*\n*/pricing\n/"]]);

	expect(visible($group, uri: $uri))->toBe($shown);
})->with([
	['', true],
	['contact', true],
	['Contact', true],
	['/contact/', true],
	['contact/form', false],
	['contacts', false],
	['blog/post', true],
	['blog/2026/a-post', true],
	// The pattern asks for something under the blog, which the blog's own page isn't
	['blog', false],
	['en/pricing', true],
	['pricing', false],
	['about', false],
]);

test('keeps a group off the listed pages', function (string $uri, bool $shown) {
	$group = makeGroup(['rules' => ['uriMode' => 'exclude', 'uris' => "checkout*\n/"]]);

	expect(visible($group, uri: $uri))->toBe($shown);
})->with([
	['', false],
	['checkout', false],
	['checkout/payment', false],
	['shop', true],
	['shop/checkout', true],
]);

test('reads patterns as text, not as regular expressions', function () {
	$group = makeGroup(['rules' => ['uriMode' => 'include', 'uris' => "shop.html\nfaq(old)\na+b"]]);

	expect(visible($group, uri: 'shop.html'))->toBeTrue()
		->and(visible($group, uri: 'shopxhtml'))->toBeFalse()
		->and(visible($group, uri: 'faq(old)'))->toBeTrue()
		->and(visible($group, uri: 'a+b'))->toBeTrue()
		->and(visible($group, uri: 'aab'))->toBeFalse();
});

test('shows a group from its start date until its end date', function () {
	$group = makeGroup(['rules' => [
		'startDate' => new DateTime('2026-12-01 00:00:00'),
		'endDate' => new DateTime('2026-12-24 18:00:00'),
	]]);

	expect(visible($group, now: new DateTime('2026-11-30 23:59:59')))->toBeFalse()
		->and(visible($group, now: new DateTime('2026-12-01 00:00:00')))->toBeTrue()
		->and(visible($group, now: new DateTime('2026-12-24 17:59:59')))->toBeTrue()
		->and(visible($group, now: new DateTime('2026-12-24 18:00:00')))->toBeFalse();
});

test('shows a group with only a start or only an end', function () {
	$starts = makeGroup(['rules' => ['startDate' => new DateTime('2026-12-01')]]);
	$ends = makeGroup(['rules' => ['endDate' => new DateTime('2026-12-01')]]);

	expect(visible($starts, now: new DateTime('2030-01-01')))->toBeTrue()
		->and(visible($starts, now: new DateTime('2020-01-01')))->toBeFalse()
		->and(visible($ends, now: new DateTime('2020-01-01')))->toBeTrue()
		->and(visible($ends, now: new DateTime('2030-01-01')))->toBeFalse();
});

test('leaves the device, the hours, the delay and the scroll distance to the browser', function () {
	$group = makeGroup(['rules' => [
		'devices' => 'mobile',
		'scheduled' => true,
		'days' => [],
		'delay' => 30,
		'scrollPercent' => 90,
	]]);

	// A page out of a static cache is the same for every device and at every hour
	expect(visible($group))->toBeTrue();
});

test('lists the groups a page gets, in order', function () {
	createGroup(['title' => 'Everywhere']);
	createGroup(['title' => 'Contact only', 'rules' => ['uriMode' => 'include', 'uris' => 'contact']]);
	createGroup(['title' => 'Disabled', 'enabled' => false]);
	createGroup(['title' => 'Members', 'rules' => ['audience' => 'loggedIn']]);

	$names = fn(array $groups): array => array_map(fn(Group $group) => $group->title, $groups);
	$visibility = plugin()->getVisibility();

	expect($names($visibility->getVisibleGroups(context())))->toBe(['Everywhere'])
		->and($names($visibility->getVisibleGroups(context('contact'))))->toBe(['Everywhere', 'Contact only'])
		->and($names($visibility->getVisibleGroups(context('contact', loggedIn: true))))->toBe(['Everywhere', 'Contact only', 'Members']);
});

test('goes by the request being handled when not told otherwise', function () {
	createGroup(['title' => 'Everywhere']);

	expect(plugin()->getVisibility()->getVisibleGroups())->toHaveCount(1);
});

test('lets other plugins have the last word', function () {
	Event::on(Visibility::class, Visibility::EVENT_DEFINE_VISIBILITY, function (GroupVisibilityEvent $event): void {
		// Say, a consent tool that hasn't been answered yet, or a campaign that's only for some visitors
		$event->visible = $event->visible && $event->context->uri !== 'landing';

		if ($event->group->title === 'Always') {
			$event->visible = true;
		}
	});

	expect(visible(makeGroup(), uri: 'landing'))->toBeFalse()
		->and(visible(makeGroup(), uri: 'contact'))->toBeTrue()
		->and(visible(makeGroup(['title' => 'Always', 'enabled' => false])))->toBeTrue();
});

test('shows a context without a site the groups on the current one', function () {
	[$primary, $german] = outletSites();
	createGroup(['title' => 'Everywhere']);
	createGroup(['title' => 'Only German', 'siteId' => $german->id, 'siteTargeting' => ['allSites' => false, 'sites' => [$german->uid]]]);

	$context = new RequestContext(siteId: null, uri: '', loggedIn: false, now: new DateTime());
	$titles = fn(): array => array_map(fn(Group $group) => $group->title, plugin()->getVisibility()->getVisibleGroups($context));
	$sites = Craft::$app->getSites();

	try {
		expect($titles())->toBe(['Everywhere']);

		$sites->setCurrentSite($german);
		plugin()->getGroups()->reset();

		expect($titles())->toBe(['Everywhere', 'Only German']);
	} finally {
		$sites->setCurrentSite($primary);
	}
});
