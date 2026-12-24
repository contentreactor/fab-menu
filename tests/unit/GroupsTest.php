<?php
declare(strict_types=1);

use ContentReactor\FabMenu\Elements\Group;
use ContentReactor\FabMenu\Events\GroupEvent;
use ContentReactor\FabMenu\migrations\Install;
use ContentReactor\FabMenu\Services\Groups;
use craft\db\{
	Query,
	Table,
};
use yii\base\Event;

test('starts out without groups', function () {
	expect(plugin()->getGroups()->getAllGroups())->toBe([])
		->and(plugin()->getGroups()->getEnabledGroups())->toBe([])
		->and(plugin()->getGroups()->getGroupById(1))->toBeNull();
});

test('saves a group with its looks, its rules and its buttons', function () {
	$group = createGroup([
		'title' => 'Contact menu',
		'appearance' => ['position' => 'top-left', 'size' => 'large', 'backgroundColor' => '#128c7e', 'triggerLabel' => 'Contact us', 'shadow' => 'none'],
		'rules' => [
			'devices' => 'mobile',
			'audience' => 'guests',
			'uriMode' => 'include',
			'uris' => "contact\n/blog/*/\n\n/",
			'startDate' => new DateTime('2026-01-01 08:00:00'),
			'scheduled' => true,
			'days' => ['6', '7'],
			'timeFrom' => '10:00:00',
			'timeTo' => '14:30',
			'delay' => 3,
			'scrollPercent' => 25,
		],
		'buttons' => [
			['type' => 'phone', 'value' => '+43 1 234 56 78', 'label' => 'Call us'],
			['type' => 'email', 'value' => 'hello@example.com', 'options' => ['subject' => 'Hello'], 'iconColor' => '#000000'],
			['type' => 'backToTop', 'icon' => 'home', 'enabled' => false],
		],
	]);

	$appearance = $group->getAppearance();
	$rules = $group->getRules();
	$buttons = $group->getButtons();

	expect($group->id)->toBeInt()
		->and($group->uid)->toBeString()
		->and($group->title)->toBe('Contact menu')
		->and($group->enabled)->toBeTrue()
		->and($group->siteId)->toBe(Craft::$app->getSites()->getPrimarySite()->id)
		->and($group->getSiteTargeting()->allSites)->toBeTrue()
		->and($group->textTranslationMethod)->toBe('language')
		->and($group->valueTranslationMethod)->toBe('none')
		->and($group->dateCreated)->toBeInstanceOf(DateTime::class)
		->and($appearance->position)->toBe('top-left')
		->and($appearance->size)->toBe('large')
		->and($appearance->backgroundColor)->toBe('#128c7e')
		->and($appearance->triggerLabel)->toBe('Contact us')
		->and($appearance->shadow)->toBe('none')
		// What wasn't set keeps its default
		->and($appearance->layout)->toBe('menu')
		->and($rules->devices)->toBe('mobile')
		->and($rules->audience)->toBe('guests')
		->and($rules->uris)->toBe(['contact', 'blog/*', '/'])
		->and($rules->startDate->format('Y-m-d H:i'))->toBe('2026-01-01 08:00')
		->and($rules->endDate)->toBeNull()
		->and($rules->scheduled)->toBeTrue()
		->and($rules->days)->toBe([6, 7])
		->and($rules->timeFrom)->toBe('10:00')
		->and($rules->timeTo)->toBe('14:30')
		->and($rules->delay)->toBe(3)
		->and($rules->scrollPercent)->toBe(25)
		->and(array_map(fn($button) => $button->type, $buttons))->toBe(['phone', 'email', 'backToTop'])
		->and(array_map(fn($button) => $button->sortOrder, $buttons))->toBe([1, 2, 3])
		->and($buttons[0]->label)->toBe('Call us')
		->and($buttons[0]->groupId)->toBe($group->id)
		->and($buttons[1]->options)->toBe(['subject' => 'Hello'])
		->and($buttons[1]->iconColor)->toBe('#000000')
		->and($buttons[2]->icon)->toBe('home')
		->and($buttons[2]->enabled)->toBeFalse();
});

test('keeps the date range to the minute across time zones', function () {
	$start = new DateTime('2026-03-29 01:30:00', new DateTimeZone('Europe/Vienna'));
	$group = createGroup(['rules' => ['startDate' => $start]]);

	expect($group->getRules()->startDate->getTimestamp())->toBe($start->getTimestamp());
});

test('finds groups by ID and by UID', function () {
	$group = createGroup();

	expect(plugin()->getGroups()->getGroupById($group->id)->uid)->toBe($group->uid)
		->and(plugin()->getGroups()->getGroupByUid($group->uid)->id)->toBe($group->id)
		->and(plugin()->getGroups()->getGroupByUid('not-a-uid'))->toBeNull();
});

test('puts new groups last', function () {
	$first = createGroup(['title' => 'First']);
	$second = createGroup(['title' => 'Second']);

	expect($second->sortOrder)->toBe($first->sortOrder + 1)
		->and(array_map(fn(Group $group) => $group->title, plugin()->getGroups()->getAllGroups()))->toBe(['First', 'Second']);
});

test('sorts groups the way their IDs are listed', function () {
	$first = createGroup(['title' => 'First']);
	$second = createGroup(['title' => 'Second']);
	$third = createGroup(['title' => 'Third']);

	plugin()->getGroups()->reorderGroups([$third->id, (string)$first->id, $second->id]);

	expect(array_map(fn(Group $group) => $group->title, plugin()->getGroups()->getAllGroups()))->toBe(['Third', 'First', 'Second']);
});

test('lists the enabled groups apart', function () {
	createGroup(['title' => 'On']);
	createGroup(['title' => 'Off', 'enabled' => false]);

	expect(array_map(fn(Group $group) => $group->title, plugin()->getGroups()->getEnabledGroups()))->toBe(['On'])
		->and(plugin()->getGroups()->getAllGroups())->toHaveCount(2);
});

test('keeps the IDs of buttons that stay, and deletes the ones that go', function () {
	$group = createGroup(['buttons' => [
		['type' => 'phone', 'value' => '+43 1 234', 'label' => 'One'],
		['type' => 'phone', 'value' => '+43 1 235', 'label' => 'Two'],
		['type' => 'phone', 'value' => '+43 1 236', 'label' => 'Three'],
	]]);
	[$one, $two, $three] = $group->getButtons();

	// Three moves to the front, Two goes, and a new one comes last
	$three->label = 'Three, first now';
	$group->setButtons([$three, $one, ['type' => 'email', 'value' => 'hello@example.com', 'label' => 'Four']]);

	expect(plugin()->getGroups()->saveGroup($group))->toBeTrue();

	$buttons = plugin()->getGroups()->getGroupById($group->id)->getButtons();

	expect(array_map(fn($button) => $button->label, $buttons))->toBe(['Three, first now', 'One', 'Four'])
		->and($buttons[0]->id)->toBe($three->id)
		->and($buttons[1]->id)->toBe($one->id)
		->and($buttons[2]->id)->not->toBeIn([$one->id, $two->id, $three->id])
		->and((new Query())->from(Install::BUTTONS)->where(['id' => $two->id])->exists())->toBeFalse();
});

test('doesn’t take over buttons of another group', function () {
	$mine = createGroup(['title' => 'Mine']);
	$theirs = createGroup(['title' => 'Theirs']);
	$stolen = clone $theirs->getButtons()[0];
	$stolen->label = 'Stolen';

	$mine->setButtons([$stolen]);
	plugin()->getGroups()->saveGroup($mine);

	$theirButtons = plugin()->getGroups()->getGroupById($theirs->id)->getButtons();
	$myButtons = plugin()->getGroups()->getGroupById($mine->id)->getButtons();

	// The other group's button is still there, and this one got a copy of its own
	expect($theirButtons)->toHaveCount(1)
		->and($theirButtons[0]->label)->toBe('Call us')
		->and($myButtons)->toHaveCount(1)
		->and($myButtons[0]->label)->toBe('Stolen')
		->and($myButtons[0]->id)->not->toBe($theirButtons[0]->id);
});

test('updates a group without making another', function () {
	$group = createGroup();
	$group->title = 'Renamed';
	$group->enabled = false;
	$group->getAppearance()->position = 'left';

	expect(plugin()->getGroups()->saveGroup($group))->toBeTrue();

	$groups = plugin()->getGroups()->getAllGroups();

	expect($groups)->toHaveCount(1)
		->and($groups[0]->id)->toBe($group->id)
		->and($groups[0]->title)->toBe('Renamed')
		->and($groups[0]->enabled)->toBeFalse()
		->and($groups[0]->getAppearance()->position)->toBe('left');
});

test('doesn’t save a group that was deleted in the meantime', function () {
	$group = createGroup();
	Craft::$app->getDb()->createCommand()->delete(Table::ELEMENTS, ['id' => $group->id])->execute();

	expect(plugin()->getGroups()->saveGroup($group))->toBeFalse()
		->and($group->getFirstError('id'))->toBe('That group doesn’t exist any more.');
});

test('refuses groups without a name', function () {
	$group = makeGroup(['title' => '  ']);

	expect(plugin()->getGroups()->saveGroup($group))->toBeFalse()
		->and($group->hasErrors('title'))->toBeTrue()
		->and($group->id)->toBeNull()
		->and(plugin()->getGroups()->getAllGroups())->toBe([]);
});

test('refuses groups whose parts have errors, and says which', function () {
	$group = makeGroup([
		'appearance' => ['position' => 'outer-space', 'backgroundColor' => 'blue', 'triggerIcon' => 'unicorn'],
		'rules' => ['uriMode' => 'include', 'uris' => '', 'delay' => 99_999],
		'buttons' => [['type' => 'phone', 'value' => '']],
	]);

	expect(plugin()->getGroups()->saveGroup($group))->toBeFalse()
		->and($group->getFirstError('appearance'))->toBe('The appearance settings have errors.')
		->and($group->getFirstError('rules'))->toBe('The visibility settings have errors.')
		->and($group->getFirstError('buttons'))->toBe('Some buttons have errors.')
		->and(array_keys($group->getAppearance()->getErrors()))->toBe(['position', 'backgroundColor', 'triggerIcon'])
		->and(array_keys($group->getRules()->getErrors()))->toBe(['uris', 'delay'])
		->and($group->getButtons()[0]->getFirstError('value'))->toBe('Phone number cannot be blank.');
});

test('refuses groups that are on no site', function () {
	$none = makeGroup(['siteTargeting' => ['allSites' => false]]);
	$gone = makeGroup(['siteTargeting' => ['allSites' => false, 'sites' => ['0f5d2c1e-7a3b-4c9d-8e1f-2a3b4c5d6e7f']]]);

	expect(plugin()->getGroups()->saveGroup($none))->toBeFalse()
		->and($none->getFirstError('siteTargeting'))->toBe('The site settings have errors.')
		->and($none->getSiteTargeting()->getFirstError('sites'))->toBe('Pick at least one site group, language or site.')
		->and(plugin()->getGroups()->saveGroup($gone))->toBeFalse()
		->and($gone->getSiteTargeting()->getFirstError('sites'))->toBe('None of the sites picked exist any more.');
});

test('saves a group for one site', function () {
	$site = Craft::$app->getSites()->getPrimarySite();
	$group = createGroup(['siteTargeting' => ['allSites' => false, 'sites' => [$site->uid]]]);

	expect($group->siteId)->toBe($site->id)
		->and($group->getSiteTargeting()->allSites)->toBeFalse()
		->and($group->getSiteTargeting()->sites)->toBe([$site->uid])
		->and($group->getSupportedSites())->toBe([$site->id]);
});

test('saves a group as it is when told not to validate', function () {
	$group = makeGroup(['title' => '']);

	expect(plugin()->getGroups()->saveGroup($group, false))->toBeTrue()
		->and($group->id)->toBeInt();
});

test('deletes a group along with its buttons', function () {
	$group = createGroup();
	$keep = createGroup(['title' => 'Keep']);

	expect(plugin()->getGroups()->deleteGroupById($group->id))->toBeTrue()
		->and(plugin()->getGroups()->getGroupById($group->id))->toBeNull()
		->and((new Query())->from(Install::BUTTONS)->where(['groupId' => $group->id])->exists())->toBeFalse()
		->and(plugin()->getGroups()->getGroupById($keep->id))->not->toBeNull()
		->and(plugin()->getGroups()->deleteGroupById($group->id))->toBeFalse()
		->and(plugin()->getGroups()->deleteGroup(makeGroup()))->toBeFalse();
});

test('keeps what it says on each site in tables that go with the site', function () {
	$db = Craft::$app->getDb();
	$schema = $db->getSchema();

	foreach ([Install::GROUPS_SITES, Install::BUTTONS_SITES] as $table) {
		$tables = array_map(fn(array $key) => $key[0], $schema->getTableSchema($schema->getRawTableName($table))->foreignKeys);

		expect($tables)->toContain($schema->getRawTableName(Table::SITES));
	}
});

test('tells listeners about saves, which they can stop', function () {
	$seen = [];

	Event::on(Groups::class, Groups::EVENT_BEFORE_SAVE_GROUP, function (GroupEvent $event) use (&$seen): void {
		$seen[] = ['before', $event->group->title, $event->isNew];
		$event->isValid = $event->group->title !== 'Forbidden';
	});
	Event::on(Groups::class, Groups::EVENT_AFTER_SAVE_GROUP, function (GroupEvent $event) use (&$seen): void {
		$seen[] = ['after', $event->group->title, $event->isNew];
	});

	$group = makeGroup(['title' => 'Allowed']);
	$forbidden = makeGroup(['title' => 'Forbidden']);

	expect(plugin()->getGroups()->saveGroup($group))->toBeTrue()
		->and(plugin()->getGroups()->saveGroup($group))->toBeTrue()
		->and(plugin()->getGroups()->saveGroup($forbidden))->toBeFalse()
		->and($forbidden->id)->toBeNull()
		->and($seen)->toBe([
			['before', 'Allowed', true],
			['after', 'Allowed', true],
			['before', 'Allowed', false],
			['after', 'Allowed', false],
			['before', 'Forbidden', true],
		]);
});

test('tells listeners about deletes, which they can stop', function () {
	$deleted = [];

	Event::on(Groups::class, Groups::EVENT_BEFORE_DELETE_GROUP, function (GroupEvent $event): void {
		$event->isValid = $event->group->title !== 'Protected';
	});
	Event::on(Groups::class, Groups::EVENT_AFTER_DELETE_GROUP, function (GroupEvent $event) use (&$deleted): void {
		$deleted[] = $event->group->title;
	});

	$protected = createGroup(['title' => 'Protected']);
	$other = createGroup(['title' => 'Other']);

	expect(plugin()->getGroups()->deleteGroup($protected))->toBeFalse()
		->and(plugin()->getGroups()->deleteGroup($other))->toBeTrue()
		->and($deleted)->toBe(['Other'])
		->and(plugin()->getGroups()->getAllGroups())->toHaveCount(1);
});

test('stores who a group is for and whether it stays once shown', function () {
	$sales = '0f5d2c1e-7a3b-4c9d-8e1f-2a3b4c5d6e7f';
	$group = createGroup(['rules' => [
		'audience' => 'loggedIn',
		'userGroups' => [$sales],
		'scrollPercent' => 30,
		'hideOnScrollBack' => false,
	]]);

	expect($group->getRules()->userGroups)->toBe([$sales])
		->and($group->getRules()->hideOnScrollBack)->toBeFalse()
		// And what a group doesn't say is the default
		->and(createGroup(['title' => 'Plain'])->getRules()->hideOnScrollBack)->toBeTrue();
});

test('loads groups whose stored settings it doesn’t know', function () {
	$group = createGroup();

	Craft::$app->getDb()->createCommand()->update(Install::GROUPS, [
		'appearance' => json_encode(['position' => 'top-right', 'fromTheFuture' => true]),
		'rules' => 'not json at all',
	], ['id' => $group->id])->execute();
	Craft::$app->getDb()->createCommand()->update(Install::BUTTONS, ['settings' => null], ['groupId' => $group->id])->execute();
	Craft::$app->getDb()->createCommand()->update(Install::BUTTONS_SITES, ['options' => '{not json'], ['buttonId' => $group->getButtons()[0]->id])->execute();
	plugin()->getGroups()->reset();

	$loaded = plugin()->getGroups()->getGroupById($group->id);

	expect($loaded->getAppearance()->position)->toBe('top-right')
		->and($loaded->getRules()->uriMode)->toBe('all')
		->and($loaded->getButtons()[0]->options)->toBe([]);
});

test('stores the shadow and the outline of a group, and how each button shows its label', function () {
	$group = createGroup([
		'appearance' => ['shadow' => 'large', 'shadowColor' => '#1E3A8A', 'outlineWidth' => 3, 'outlineColor' => 'f59e0b'],
		'buttons' => [
			['type' => 'phone', 'value' => '+43 1 234', 'labelMode' => 'always', 'outlineColor' => '#ffffff'],
			['type' => 'backToTop'],
		],
	]);
	plugin()->getGroups()->reset();

	$loaded = plugin()->getGroups()->getGroupById($group->id);
	$appearance = $loaded->getAppearance();
	[$phone, $up] = $loaded->getButtons();

	expect([$appearance->shadow, $appearance->shadowColor, $appearance->outlineWidth, $appearance->outlineColor])
		->toBe(['large', '#1e3a8a', 3, '#f59e0b'])
		->and([$phone->labelMode, $phone->outlineColor])->toBe(['always', '#ffffff'])
		->and($phone->getLabelMode()?->value)->toBe('always')
		// Blank for the group's
		->and([$up->labelMode, $up->outlineColor])->toBe(['', ''])
		->and($up->getLabelMode())->toBeNull();
});

test('reads the shadow of groups from before there were sizes as the one there was, or none', function (mixed $stored, string $shadow) {
	$group = createGroup();

	Craft::$app->getDb()->createCommand()->update(Install::GROUPS, [
		'appearance' => json_encode(['position' => 'top-right', 'shadow' => $stored]),
	], ['id' => $group->id])->execute();
	plugin()->getGroups()->reset();

	expect(plugin()->getGroups()->getGroupById($group->id)->getAppearance()->shadow)->toBe($shadow);
})->with([
	'on' => [true, 'medium'],
	'off' => [false, 'none'],
]);

test('refuses shadows, outlines and labels it doesn’t know', function () {
	$group = makeGroup([
		'appearance' => ['shadow' => 'enormous', 'outlineWidth' => 11, 'outlineColor' => 'see-through'],
		'buttons' => [['type' => 'phone', 'value' => '+43 1 234', 'labelMode' => 'sometimes', 'outlineColor' => 'see-through']],
	]);

	expect(plugin()->getGroups()->saveGroup($group))->toBeFalse()
		->and(array_keys($group->getAppearance()->getErrors()))->toBe(['shadow', 'outlineWidth', 'outlineColor'])
		->and(array_keys($group->getButtons()[0]->getErrors()))->toBe(['outlineColor', 'labelMode']);
});

test('is a menu only when there is more than one button to hide', function () {
	$one = makeGroup();
	$two = makeGroup(['buttons' => [
		['type' => 'phone', 'value' => '+43 1 234'],
		['type' => 'email', 'value' => 'hello@example.com'],
	]]);
	$stack = makeGroup(['appearance' => ['layout' => 'stack'], 'buttons' => [
		['type' => 'phone', 'value' => '+43 1 234'],
		['type' => 'email', 'value' => 'hello@example.com'],
	]]);
	$oneShown = makeGroup(['buttons' => [
		['type' => 'phone', 'value' => '+43 1 234'],
		['type' => 'email', 'value' => 'hello@example.com', 'enabled' => false],
	]]);

	expect($one->isMenu())->toBeFalse()
		->and($two->isMenu())->toBeTrue()
		->and($stack->isMenu())->toBeFalse()
		->and($oneShown->isMenu())->toBeFalse();
});
