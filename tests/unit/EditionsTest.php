<?php
declare(strict_types=1);

use ContentReactor\FabMenu\migrations\Install;
use ContentReactor\FabMenu\Models\Group;
use ContentReactor\FabMenu\Plugin;

/**
 * Puts groups in the database the way a site has them that was on Pro: more of them than Lite adds itself.
 *
 * @return Group[] The groups, in order
 */
function groupsFromPro(string ...$names): array
{
	useEdition(Plugin::EDITION_PRO);

	foreach ($names as $name) {
		createGroup(['name' => $name]);
	}

	useEdition(Plugin::EDITION_LITE);

	return plugin()->getGroups()->getAllGroups();
}

test('comes in a Lite and a Pro edition, and installs as Lite', function () {
	expect(Plugin::editions())->toBe(['lite', 'pro'])
		->and(Plugin::editions()[0])->toBe(Plugin::EDITION_LITE)
		->and(Plugin::LITE_GROUPS)->toBe(1);
});

test('knows which edition it is on', function () {
	expect(plugin()->isPro())->toBeTrue();

	useEdition(Plugin::EDITION_LITE);

	expect(plugin()->isPro())->toBeFalse();
});

test('tells templates which edition it is on', function () {
	$view = Craft::$app->getView();

	expect($view->renderString('{{ craft.fabMenu.isPro ? "pro" : "lite" }}'))->toBe('pro');

	useEdition(Plugin::EDITION_LITE);

	expect($view->renderString('{{ craft.fabMenu.isPro ? "pro" : "lite" }}'))->toBe('lite');
});

test('has as many groups as a site needs on Pro', function () {
	createGroup(['name' => 'One']);
	createGroup(['name' => 'Two']);
	createGroup(['name' => 'Three']);

	$groups = plugin()->getGroups();

	expect($groups->canCreateGroup())->toBeTrue()
		->and($groups->getAvailableGroups())->toHaveCount(3)
		->and(plugin()->getVisibility()->getVisibleGroups(context()))->toHaveCount(3);
});

test('has one group on Lite, with as many buttons as it needs', function () {
	useEdition(Plugin::EDITION_LITE);
	$groups = plugin()->getGroups();

	expect($groups->canCreateGroup())->toBeTrue();

	$group = createGroup(['name' => 'Contact', 'buttons' => array_fill(0, 12, ['type' => 'phone', 'value' => '+43 1 234 56 78'])]);

	expect($groups->canCreateGroup())->toBeFalse()
		->and($group->getButtons())->toHaveCount(12)
		->and($groups->isAvailable($group))->toBeTrue()
		->and(plugin()->getVisibility()->getVisibleGroups(context()))->toHaveCount(1);
});

test('doesn’t save a second group on Lite, and says why', function () {
	useEdition(Plugin::EDITION_LITE);
	createGroup(['name' => 'Contact']);

	$second = makeGroup(['name' => 'Page tools']);

	expect(plugin()->getGroups()->saveGroup($second))->toBeFalse()
		->and($second->id)->toBeNull()
		->and($second->getFirstError('edition'))->toBe('FAB Menu Lite comes with one group. FAB Menu Pro has as many as you need.')
		->and(plugin()->getGroups()->getAllGroups())->toHaveCount(1);
});

test('still saves changes to its one group on Lite', function () {
	useEdition(Plugin::EDITION_LITE);
	$group = createGroup(['name' => 'Contact']);
	$group->name = 'Contact menu';

	expect(plugin()->getGroups()->saveGroup($group))->toBeTrue()
		->and(plugin()->getGroups()->getGroupById($group->id)->name)->toBe('Contact menu');
});

test('makes room for another group on Lite once its one is deleted', function () {
	useEdition(Plugin::EDITION_LITE);
	$groups = plugin()->getGroups();
	$group = createGroup(['name' => 'Contact']);

	expect($groups->deleteGroup($group))->toBeTrue()
		->and($groups->canCreateGroup())->toBeTrue()
		->and($groups->saveGroup(makeGroup(['name' => 'Page tools'])))->toBeTrue();
});

test('keeps the groups a site has from Pro, and shows the first of them on Lite', function () {
	[$first, $second, $third] = groupsFromPro('Contact', 'Page tools', 'Campaign');
	$groups = plugin()->getGroups();
	$names = fn(array $list): array => array_map(fn(Group $group) => $group->name, $list);

	expect($names($groups->getAllGroups()))->toBe(['Contact', 'Page tools', 'Campaign'])
		->and($names($groups->getAvailableGroups()))->toBe(['Contact'])
		->and($groups->isAvailable($first))->toBeTrue()
		->and($groups->isAvailable($second))->toBeFalse()
		->and($groups->isAvailable($third))->toBeFalse()
		->and($groups->canCreateGroup())->toBeFalse()
		->and($names(plugin()->getVisibility()->getVisibleGroups(context())))->toBe(['Contact'])
		->and(plugin()->getVisibility()->isVisible($second, context()))->toBeFalse();

	// Nothing was taken away: the others are back the moment the site is
	useEdition(Plugin::EDITION_PRO);

	expect($names(plugin()->getVisibility()->getVisibleGroups(context())))->toBe(['Contact', 'Page tools', 'Campaign']);
});

test('shows the first group in the list on Lite, whichever it is and whether or not it’s switched on', function () {
	[$first, $second] = groupsFromPro('Contact', 'Page tools');
	$groups = plugin()->getGroups();
	$names = fn(): array => array_map(fn(Group $group) => $group->name, plugin()->getVisibility()->getVisibleGroups(context()));

	// Dragging another group to the top is how a site picks the one it keeps
	$groups->reorderGroups([$second->id, $first->id]);

	expect($names())->toBe(['Page tools']);

	// And a first group that is switched off doesn't hand its place to the next
	Craft::$app->getDb()->createCommand()->update(Install::GROUPS, ['enabled' => false], ['id' => $second->id])->execute();
	$groups->reset();

	expect($names())->toBe([]);
});

test('lets the groups Lite leaves off the site be changed and deleted', function () {
	[, $second] = groupsFromPro('Contact', 'Page tools');
	$groups = plugin()->getGroups();
	$second->name = 'Tools';

	expect($groups->saveGroup($second))->toBeTrue()
		->and($groups->getGroupById($second->id)->name)->toBe('Tools')
		->and($groups->deleteGroup($second))->toBeTrue()
		->and($groups->getAllGroups())->toHaveCount(1);
});

test('adds only the first group to a page on Lite', function () {
	[$first, $second] = groupsFromPro('Contact', 'Page tools');

	$html = $this->get('/')->assertOk()->content;

	expect(substr_count($html, 'data-crfab='))->toBe(1)
		->and($html)->toContain('data-crfab="' . $first->uid . '"')
		->and($html)->not->toContain($second->uid);
});

test('prints nothing from a template for a group Lite leaves off the site', function () {
	[$first, $second] = groupsFromPro('Contact', 'Page tools');
	$view = Craft::$app->getView();

	expect($view->renderString('{{ craft.fabMenu.renderGroup(id) }}', ['id' => $first->id]))->toContain('data-crfab="' . $first->uid . '"')
		->and($view->renderString('{{ craft.fabMenu.renderGroup(id) }}', ['id' => $second->id]))->toBe('')
		->and($view->renderString('{{ craft.fabMenu.renderGroup(uid) }}', ['uid' => $second->uid]))->toBe('')
		->and($view->renderString('{{ craft.fabMenu.renderGroup(group) }}', ['group' => $second]))->toBe('');
});

test('previews a group that isn’t stored yet on either edition', function () {
	useEdition(Plugin::EDITION_LITE);
	createGroup(['name' => 'Contact']);

	// Whether it can be stored is another question, which saving it answers
	expect(plugin()->getGroups()->isAvailable(makeGroup()))->toBeTrue()
		->and(plugin()->getFrontend()->renderGroup(makeGroup()))->toContain('class="crfab ');
});

test('goes by a group’s dates on Pro, and shows it at any time on Lite', function () {
	$group = createGroup(['rules' => ['startDate' => new DateTime('+1 week'), 'endDate' => new DateTime('+2 weeks')]]);
	$visibility = plugin()->getVisibility();

	expect($visibility->isVisible($group, context()))->toBeFalse()
		->and($visibility->isVisible($group, context(now: new DateTime('+10 days'))))->toBeTrue()
		->and($visibility->isVisible($group, context(now: new DateTime('+3 weeks'))))->toBeFalse();

	useEdition(Plugin::EDITION_LITE);

	expect($visibility->isVisible($group, context()))->toBeTrue()
		->and($visibility->isVisible($group, context(now: new DateTime('+10 days'))))->toBeTrue()
		->and($visibility->isVisible($group, context(now: new DateTime('+3 weeks'))))->toBeTrue();
});

test('goes by a group’s opening hours on Pro, and shows it around the clock on Lite', function () {
	$group = createGroup(['rules' => ['scheduled' => true, 'days' => [1], 'timeFrom' => '09:00', 'timeTo' => '12:00', 'delay' => 3]]);
	$frontend = plugin()->getFrontend();

	expect($frontend->getClientConfig($group))->toHaveKey('schedule')->toHaveKey('delay', 3);

	useEdition(Plugin::EDITION_LITE);

	expect($frontend->getClientConfig($group))->not->toHaveKey('schedule')
		// What both editions have still holds the group back
		->toHaveKey('delay', 3);
});

test('doesn’t hold a group back for opening hours Lite doesn’t go by', function () {
	$group = createGroup(['rules' => ['scheduled' => true]]);
	$frontend = plugin()->getFrontend();

	expect($frontend->getGroupAttributes($group)['hidden'])->toBeTrue()
		->and($frontend->renderGroup($group))->toContain(' hidden');

	useEdition(Plugin::EDITION_LITE);

	expect($frontend->getGroupAttributes($group)['hidden'])->toBeFalse()
		->and($frontend->renderGroup($group))->not->toContain(' hidden');
});

test('pushes clicks to the data layer on Pro only', function () {
	plugin()->getSettings()->trackClicks = true;
	$group = createGroup();
	$frontend = plugin()->getFrontend();

	expect($frontend->getClientConfig($group))->toHaveKey('track', 'fab_click');

	useEdition(Plugin::EDITION_LITE);

	expect($frontend->getClientConfig($group))->not->toHaveKey('track')
		->and($frontend->renderGroup($group))->not->toContain('fab_click');
});

test('keeps the dates and opening hours a group has from Pro, for the day the site is back on it', function () {
	$group = createGroup(['rules' => [
		'startDate' => new DateTime('+1 week'),
		'scheduled' => true,
		'days' => [6, 7],
		'timeFrom' => '10:00',
		'timeTo' => '14:00',
	]]);
	$groups = plugin()->getGroups();
	$rules = $group->getRules();

	expect($rules->hasProRules())->toBeTrue()
		->and($rules->inForce())->toBe($rules);

	useEdition(Plugin::EDITION_LITE);

	// What the site goes by is a copy without them, and the rules themselves are as they were
	expect($rules->inForce())->not->toBe($rules)
		->and($rules->inForce()->hasProRules())->toBeFalse()
		->and($rules->inForce()->days)->toBe([6, 7])
		->and($rules->hasProRules())->toBeTrue();

	// Saving the group on Lite stores them again
	$group->name = 'Weekend line';

	expect($groups->saveGroup($group))->toBeTrue();

	$groups->reset();
	$stored = $groups->getGroupById($group->id)->getRules();

	expect($stored->startDate)->not->toBeNull()
		->and($stored->scheduled)->toBeTrue()
		->and($stored->days)->toBe([6, 7])
		->and($stored->timeFrom)->toBe('10:00');

	useEdition(Plugin::EDITION_PRO);

	expect(plugin()->getVisibility()->isVisible($groups->getGroupById($group->id), context()))->toBeFalse();
});

test('has rules without dates or opening hours go by themselves on either edition', function () {
	$rules = makeGroup(['rules' => ['delay' => 2, 'scrollPercent' => 30]])->getRules();

	expect($rules->hasProRules())->toBeFalse()
		->and($rules->inForce())->toBe($rules);

	useEdition(Plugin::EDITION_LITE);

	expect($rules->inForce())->toBe($rules);
});
