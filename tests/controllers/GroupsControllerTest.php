<?php
declare(strict_types=1);

use ContentReactor\FabMenu\Elements\Group;
use ContentReactor\FabMenu\Plugin;
use craft\enums\CmsEdition;
use markhuot\craftpest\factories\User as UserFactory;
use yii\web\ForbiddenHttpException;

test('lists the groups', function () {
	createGroup(['title' => 'Contact menu', 'appearance' => ['position' => 'top-left']]);
	createGroup(['title' => 'Page tools', 'enabled' => false, 'buttons' => [['type' => 'backToTop'], ['type' => 'share']]]);

	$response = getCp($this, 'fab-menu')->assertOk();

	preg_match('/tableData: (\[.*?\]),\n/s', $response->content, $match);
	$rows = json_decode($match[1] ?? '[]', true);

	expect(array_column($rows, 'title'))->toBe(['Contact menu', 'Page tools'])
		->and(array_column($rows, 'status'))->toBe([true, false])
		->and(array_column($rows, 'buttons'))->toBe([1, 2])
		->and(array_column($rows, 'position'))->toBe(['Top left', 'Bottom right'])
		->and($rows[0]['url'])->toEndWith('fab-menu/groups/' . $rows[0]['id']);

	$response->assertSee('New group')
		->assertSee("deleteAction: 'fab-menu/groups/delete'")
		->assertSee("reorderAction: 'fab-menu/groups/reorder'")
		// Pro has nothing to say about how many groups there are, or about any of them being left off the site
		->assertDontSee('id="crfab-edition"')
		->assertDontSee('crfab-groups--held')
		->assertDontSee("name: 'place'");

	expect(array_column($rows, 'place'))->toBe([null, null]);
});

test('prints what goes into the cells of the list as text', function () {
	onCraftPro(function () {
		$site = Craft::$app->getSites()->getPrimarySite();
		$name = $site->getName();
		$site->setName('Bikes <b>& Co</b>');

		try {
			createGroup(['title' => 'Contact menu', 'siteTargeting' => ['allSites' => false, 'sites' => [$site->uid]]]);

			// The table prints these cells as markup
			expect(listedGroups(getCp($this, 'fab-menu')->assertOk()->content)[0]['sites'])->toBe('Bikes &lt;b&gt;&amp; Co&lt;/b&gt;');
		} finally {
			$site->setName($name);
		}
	});
});

/**
 * @return array<int, array<string, mixed>> The rows the list of groups was given
 */
function listedGroups(string $html): array
{
	preg_match('/tableData: (\[.*?\]),\n/s', $html, $match);

	return json_decode($match[1] ?? '[]', true);
}

test('offers Lite its one group, and says where it stops once it has it', function () {
	useEdition(Plugin::EDITION_LITE);

	getCp($this, 'fab-menu')
		->assertOk()
		->assertSee('fab-menu/groups/new')
		->assertDontSee('id="crfab-edition"');

	createGroup(['title' => 'Contact menu']);

	$response = getCp($this, 'fab-menu')->assertOk();

	$response->assertDontSee('fab-menu/groups/new')
		->assertSee('id="crfab-edition"')
		->assertSee('FAB Menu Lite comes with one group. FAB Menu Pro has as many as you need.');

	expect(array_column(listedGroups($response->content), 'status'))->toBe([true]);
});

test('lists the groups a site has from Pro on Lite, with every one but the first marked as off the site, and why', function () {
	createGroup(['title' => 'Contact menu']);
	createGroup(['title' => 'Page tools']);
	createGroup(['title' => 'Campaign bar', 'enabled' => false]);
	useEdition(Plugin::EDITION_LITE);

	$response = getCp($this, 'fab-menu')->assertOk();
	$rows = listedGroups($response->content);
	$why = 'Off the site: FAB Menu Lite shows only the first group in the list.';

	// Which group is the first changes with a drag, and the list hears nothing of it. So a row has what it is in
	// either place, and the stylesheet goes by where it is.
	expect(array_column($rows, 'title'))->toBe(['Contact menu', 'Page tools', 'Campaign bar'])
		->and(array_column($rows, 'status'))->toBe([true, true, false])
		->and(array_column($rows, 'place'))->toBe([
			'<span class="crfab-held__first">Live</span><span class="crfab-held__rest">' . $why . '</span>',
			'<span class="crfab-held__first">Live</span><span class="crfab-held__rest">' . $why . '</span>',
			'<span class="crfab-held__first">Disabled</span><span class="crfab-held__rest">' . $why . '</span>',
		]);

	$response->assertDontSee('fab-menu/groups/new')
		->assertSee('<div class="crfab-groups crfab-groups--held">', false)
		->assertSee('{"name":"place","title":"Status"}', false)
		->assertSee('FAB Menu Lite shows the first group in the list. The others are kept as they are, and are back on the site with FAB Menu Pro. To show a different one, drag it to the top.')
		// They can still be dragged, which is how another one gets to be the first
		->assertSee("reorderAction: 'fab-menu/groups/reorder'");
});

test('has the rules that tell the first row of the list from the others in the control panel stylesheet', function () {
	$css = file_get_contents(dirname((new ReflectionClass(ContentReactor\FabMenu\Web\Assets\Cp\CpAsset::class))->getFileName()) . '/dist/css/app.css');

	// One line per row is shown: the one for the place it is in
	expect($css)->toContain('.crfab-groups--held .vuetable-body tr:first-child .crfab-held__rest')
		->toContain('.crfab-groups--held .vuetable-body tr:not(:first-child) .crfab-held__first')
		// And the rows the edition leaves off the site look the part, dot included
		->toContain('.crfab-groups--held .vuetable-body tr:not(:first-child)>td{')
		->toContain('.crfab-groups--held .vuetable-body tr:not(:first-child) .status{');
});

test('has no screen for a second group on Lite', function () {
	useEdition(Plugin::EDITION_LITE);

	getCp($this, 'fab-menu/groups/new')->assertOk();

	createGroup();

	getCp($this, 'fab-menu/groups/new');
})->throws(ForbiddenHttpException::class, 'FAB Menu Lite comes with one group. FAB Menu Pro has as many as you need.');

test('doesn’t save a second group on Lite, and says why', function () {
	useEdition(Plugin::EDITION_LITE);
	createGroup();

	// From a screen that was open before the first group was saved, say
	$response = postCpAction($this, 'fab-menu/groups/save', groupPost(['title' => 'Page tools']));

	$response->assertStatus(400);

	expect(jsonOf($response)['message'])->toBe('FAB Menu Lite comes with one group. FAB Menu Pro has as many as you need.')
		->and(array_keys(jsonOf($response)['errors']))->toBe(['edition'])
		->and(plugin()->getGroups()->getAllGroups())->toHaveCount(1);
});

test('says on its screen when a group is one Lite leaves off the site', function () {
	$first = createGroup(['title' => 'Contact menu']);
	$second = createGroup(['title' => 'Page tools']);
	$warning = 'This group is not on the site: FAB Menu Lite shows the first group in the list, and FAB Menu Pro all of them.';

	getCp($this, "fab-menu/groups/$second->id")->assertOk()->assertDontSee($warning);

	useEdition(Plugin::EDITION_LITE);

	getCp($this, "fab-menu/groups/$first->id")->assertOk()->assertDontSee($warning);
	getCp($this, "fab-menu/groups/$second->id")->assertOk()->assertSee($warning);

	// And it can still be changed there, for the day it's back
	postCpAction($this, 'fab-menu/groups/save', groupPost(['groupId' => $second->id, 'title' => 'Tools']))->assertOk();

	expect(plugin()->getGroups()->getGroupById($second->id)->title)->toBe('Tools');
});

test('has the dates and the opening hours on a group’s screen on Pro, and a word about them on Lite', function () {
	$group = createGroup();
	$tip = 'Showing a group from one date to another, or only during opening hours, comes with FAB Menu Pro.';

	getCp($this, "fab-menu/groups/$group->id")
		->assertOk()
		->assertSee('name="rules[startDate][date]"')
		->assertSee('name="rules[endDate][date]"')
		->assertSee('name="rules[scheduled]"')
		->assertSee('name="rules[timeFrom]"')
		->assertDontSee($tip);

	useEdition(Plugin::EDITION_LITE);

	$html = getCp($this, "fab-menu/groups/$group->id")->assertOk()->assertSee($tip)->content;

	expect($html)->not->toContain('rules[startDate]')
		->not->toContain('rules[endDate]')
		->not->toContain('rules[scheduled]')
		->not->toContain('rules[days]')
		->not->toContain('rules[timeFrom]')
		->not->toContain('rules[timeTo]')
		// The rules both editions have are where they were
		->toContain('name="rules[devices]"')
		->toContain('name="rules[delay]"')
		->toContain('name="rules[scrollPercent]"');
});

test('warns on Lite that a group’s dates and opening hours from Pro don’t count', function () {
	$group = createGroup(['rules' => ['scheduled' => true]]);
	$warning = 'This group has dates or opening hours from FAB Menu Pro. They are kept, but FAB Menu Lite doesn’t go by them: the group is shown at any time.';

	getCp($this, "fab-menu/groups/$group->id")->assertOk()->assertDontSee($warning);

	useEdition(Plugin::EDITION_LITE);

	getCp($this, "fab-menu/groups/$group->id")
		->assertOk()
		->assertSee($warning)
		->assertDontSee('Showing a group from one date to another');
});

test('leaves the dates and opening hours a group has from Pro alone when it’s saved on Lite', function () {
	$group = createGroup(['rules' => [
		'startDate' => new DateTime('2026-12-01 08:00'),
		'scheduled' => true,
		'days' => [6, 7],
		'timeFrom' => '10:00',
		'timeTo' => '14:00',
	]]);

	useEdition(Plugin::EDITION_LITE);

	// The screen doesn't post them on Lite, and a request that does anyway changes nothing
	postCpAction($this, 'fab-menu/groups/save', groupPost(['groupId' => $group->id, 'title' => 'Weekend line', 'rules' => [
		'startDate' => ['date' => '', 'time' => ''],
		'scheduled' => '',
		'days' => ['1'],
		'timeFrom' => '00:00',
		'delay' => '5',
	]]))->assertOk();

	$stored = plugin()->getGroups()->getGroupById($group->id);
	$rules = $stored->getRules();

	expect($stored->title)->toBe('Weekend line')
		->and($rules->delay)->toBe(5)
		->and($rules->startDate?->format('Y-m-d'))->toBe('2026-12-01')
		->and($rules->scheduled)->toBeTrue()
		->and($rules->days)->toBe([6, 7])
		->and($rules->timeFrom)->toBe('10:00');
});

test('doesn’t take dates or opening hours for a new group on Lite', function () {
	useEdition(Plugin::EDITION_LITE);

	postCpAction($this, 'fab-menu/groups/save', groupPost(['rules' => [
		'startDate' => ['date' => '2026-12-01', 'time' => '08:00', 'timezone' => 'Europe/Vienna'],
		'scheduled' => '1',
		'days' => ['6'],
	]]))->assertOk();

	$rules = plugin()->getGroups()->getAllGroups()[0]->getRules();

	expect($rules->hasProRules())->toBeFalse()
		->and($rules->days)->toBe([1, 2, 3, 4, 5]);
});

test('says so when there are no groups yet', function () {
	getCp($this, 'fab-menu')
		->assertOk()
		->assertSee('tableData: [],')
		->assertSee('No groups yet. Create one to put buttons on the site.');
});

test('shows the screen for a new group', function () {
	$response = getCp($this, 'fab-menu/groups/new')->assertOk();

	$response->assertSee('Create a new group')
		->assertSee('name="title"')
		// The site the group is made on, which is the only one there is
		->assertSee('name="siteId" value="' . Craft::$app->getSites()->getPrimarySite()->id . '"')
		->assertDontSee('href="#sites"')
		->assertDontSee('name="enabledForSite"')
		->assertSee('id="crfab-buttons"')
		->assertSee('This group has no buttons yet.')
		->assertSee('name="appearance[position]"')
		->assertSee('name="rules[uris]"')
		->assertSee('name="rules[hideOnScrollBack]"')
		->assertSee('id="crfab-preview-stage"')
		->assertSee('fab-menu/groups/save')
		->assertSee('new Craft.FabMenu.GroupEditor(')
		->assertDontSee('name="groupId"');

	// The tabs the three panes go by
	expect($response->content)->toMatch('/href="#buttons"/')
		->and($response->content)->toMatch('/href="#appearance"/')
		->and($response->content)->toMatch('/href="#visibility"/')
		// The editor's script, and the front end's for the preview
		->and($response->content)->toMatch('/<script[^>]+cpresources\/[^"]+\/js\/app\.js/');
});

test('shows a group with what it has stored', function () {
	$group = createGroup([
		'title' => 'Contact menu',
		'appearance' => ['position' => 'top-left', 'triggerLabel' => 'Contact us', 'backgroundColor' => '#128c7e'],
		'rules' => ['uriMode' => 'include', 'uris' => "contact\nblog/*", 'scheduled' => true],
		'buttons' => [
			['type' => 'email', 'value' => 'hello@example.com', 'label' => 'Write to us', 'options' => ['subject' => 'Hello']],
			['type' => 'share'],
		],
	]);
	[$email, $share] = $group->getButtons();

	$response = getCp($this, "fab-menu/groups/$group->id")->assertOk();
	$html = $response->content;

	$response->assertSee('Contact menu')
		->assertSee('name="groupId" value="' . $group->id . '"')
		->assertSee('name="buttons[' . $email->id . '][id]" value="' . $email->id . '"')
		->assertSee('name="buttons[' . $email->id . '][options][email][subject]"')
		->assertSee('name="buttons[' . $share->id . '][options][share][feedback]"')
		->assertSee('value="hello@example.com"')
		->assertSee('value="Contact us"')
		->assertSee('value="128c7e"')
		->assertSee("contact\nblog/*");

	// Stored buttons start out collapsed, and the action each one has is the one picked
	expect(substr_count($html, 'class="crfab-card is-collapsed"'))->toBe(2)
		->and($html)->toMatch('/<option value="email" selected/')
		->and($html)->toMatch('/<option value="share" selected/')
		->and($html)->toMatch('/<option value="top-left" selected/');
});

test('offers every position, and a distance only from the edges a position holds on to', function () {
	$html = getCp($this, 'fab-menu/groups/new')->assertOk()->content;

	preg_match('/<select[^>]*name="appearance\[position\]"[^>]*>(.*?)<\/select>/s', $html, $select);
	preg_match_all('/<option value="([^"]*)"/', $select[1] ?? '', $options);

	expect($options[1])->toBe(['bottom-right', 'bottom', 'bottom-left', 'right', 'left', 'top-right', 'top', 'top-left'])
		// Not from the side for a group between the sides, and not from the top or bottom for one halfway down
		->and($html)->toMatch('/id="appearance-offsetX-field"[^>]*data-crfab-if="appearance\[position\]=bottom-right\|bottom-left\|right\|left\|top-right\|top-left"/')
		->and($html)->toMatch('/id="appearance-offsetY-field"[^>]*data-crfab-if="appearance\[position\]=bottom-right\|bottom\|bottom-left\|top-right\|top\|top-left"/');
});

test('asks for the group’s label whatever its layout, as a stack needs a name as much as a menu', function () {
	$html = getCp($this, 'fab-menu/groups/new')->assertOk()->content;

	preg_match('/<div[^>]*id="appearance-triggerLabel-field"[^>]*>/', $html, $field);

	expect($field[0] ?? '')->not->toBe('')
		->not->toContain('data-crfab-if')
		->and($html)->toContain('Group label');
});

test('shows a button’s default label where its label is blank', function () {
	$group = createGroup(['buttons' => [['type' => 'email', 'value' => 'hello@example.com']]]);

	$html = getCp($this, 'fab-menu/groups/' . $group->id)->assertOk()->content;

	expect($html)->toMatch('/<input[^>]*name="buttons\[[^\]]+\]\[label\]"[^>]*placeholder="Send an email"/')
		->and($html)->toContain('data-fallback="Send an email">Send an email</span>');
});

test('asks about scrolling back only where there is a scroll distance', function () {
	$html = getCp($this, 'fab-menu/groups/new')->assertOk()->content;

	expect($html)->toMatch('/id="rules-hideOnScrollBack-field"[^>]*data-crfab-if="rules\[scrollPercent\]!=\|0"/')
		// On, unless a group says otherwise
		->and($html)->toMatch('/<button[^>]*id="rules-hideOnScrollBack"[^>]*aria-checked="true"/');
});

test('offers the user groups to show a group to, where Craft has user groups', function () {
	// Craft's Solo edition has no users to tell apart
	getCp($this, 'fab-menu/groups/new')->assertOk()->assertDontSee('name="rules[userGroups]');

	onCraftPro(function () {
		getCp($this, 'fab-menu/groups/new')->assertOk()->assertDontSee('name="rules[userGroups]');

		$members = createUserGroup('Members');
		$press = createUserGroup('Press');
		$group = createGroup(['rules' => ['audience' => 'loggedIn', 'userGroups' => [$press->uid]]]);

		$html = getCp($this, "fab-menu/groups/$group->id")->assertOk()->content;

		expect($html)->toMatch('/id="rules-userGroups-field"[^>]*data-crfab-if="rules\[audience\]=loggedIn"/')
			->and($html)->toMatch('/<input type="checkbox"[^>]*name="rules\[userGroups\]\[\]"[^>]*value="' . $members->uid . '"(?![^>]*checked)[^>]*>/')
			->and($html)->toMatch('/<input type="checkbox"[^>]*name="rules\[userGroups\]\[\]"[^>]*value="' . $press->uid . '"[^>]*checked/')
			->and($html)->toContain('Members')
			->and($html)->toContain('Press');
	});
});

test('saves who a group is for, where it sits and whether it stays once shown', function () {
	$sales = '0f5d2c1e-7a3b-4c9d-8e1f-2a3b4c5d6e7f';

	postCpAction($this, 'fab-menu/groups/save', groupPost([
		'appearance' => ['position' => 'bottom', 'shape' => 'square'],
		'rules' => ['audience' => 'loggedIn', 'userGroups' => [$sales], 'scrollPercent' => '30', 'hideOnScrollBack' => ''],
	]))->assertOk();

	$group = plugin()->getGroups()->getAllGroups()[0];

	expect($group->getAppearance()->position)->toBe('bottom')
		->and($group->getAppearance()->getRadius())->toBe('0')
		->and($group->getRules()->userGroups)->toBe([$sales])
		->and($group->getRules()->hideOnScrollBack)->toBeFalse();

	// No box ticked is every logged-in user again
	postCpAction($this, 'fab-menu/groups/save', groupPost([
		'groupId' => $group->id,
		'rules' => ['audience' => 'loggedIn', 'userGroups' => ''],
	]))->assertOk();

	expect(plugin()->getGroups()->getGroupById($group->id)->getRules()->userGroups)->toBe([])
		->and(plugin()->getGroups()->getGroupById($group->id)->getRules()->hideOnScrollBack)->toBeTrue();
});

test('saves with the keyboard shortcut, and stays on the group', function () {
	// Craft only gives a screen the shortcut when one of its actions asks for it
	$html = getCp($this, 'fab-menu/groups/new')->assertOk()->content;

	preg_match('/data-actions=\'([^\']*)\'/', $html, $match);
	$actions = json_decode(html_entity_decode($match[1] ?? '[]', ENT_QUOTES), true);
	$shortcuts = array_values(array_filter($actions, fn(array $action): bool => !empty($action['shortcut'])));

	expect($shortcuts)->toHaveCount(1)
		->and($shortcuts[0]['label'])->toBe('Save and continue editing')
		->and($shortcuts[0]['retainScroll'])->toBeTrue()
		->and(Craft::$app->getSecurity()->validateData($shortcuts[0]['redirect']))->toBe('fab-menu/groups/{id}');

	// Which is where saving with it leads: back to the group, new or not
	forgetPage();

	$response = $this->actingAs(admin(...))
		->http('post', '/admin')
		->withCsrfToken()
		->setBody(['action' => 'fab-menu/groups/save', 'redirect' => $shortcuts[0]['redirect'], ...groupPost()])
		->send();

	$group = plugin()->getGroups()->getAllGroups()[0];

	// The path is completed the way the control panel completes its own, with /admin in front
	$response->assertRedirect()->assertLocationPath("fab-menu/groups/$group->id");
});

test('doesn’t have a screen for groups that don’t exist', function () {
	$this->withExceptionHandling();

	getCp($this, 'fab-menu/groups/999999')->assertNotFound();
});

test('saves a new group', function () {
	$response = postCpAction($this, 'fab-menu/groups/save', groupPost([
		'title' => ' Contact menu ',
		'appearance' => ['position' => 'top-left', 'backgroundColor' => '128C7E', 'offsetX' => '', 'shadow' => 'none'],
		'rules' => ['uriMode' => 'include', 'uris' => "contact\n/blog/*", 'delay' => '3'],
		'buttons' => [
			'new1' => [
				'type' => 'email',
				'value' => 'hello@example.com',
				'label' => 'Write to us',
				'iconColor' => 'fff',
				'options' => ['email' => ['subject' => 'Hello', 'body' => '']],
			],
			'new2' => ['enabled' => '', 'type' => 'share', 'label' => '', 'icon' => 'heart', 'options' => ['share' => ['feedback' => 'Sent']]],
		],
	]))->assertOk();

	$groups = plugin()->getGroups()->getAllGroups();
	$group = $groups[0];
	$buttons = $group->getButtons();

	expect($groups)->toHaveCount(1)
		->and(jsonOf($response)['message'])->toBe('Group saved.')
		->and($group->title)->toBe('Contact menu')
		->and($group->enabled)->toBeTrue()
		->and($group->siteId)->toBe(Craft::$app->getSites()->getPrimarySite()->id)
		->and($group->getSiteTargeting()->allSites)->toBeTrue()
		->and($group->getAppearance()->position)->toBe('top-left')
		->and($group->getAppearance()->backgroundColor)->toBe('#128c7e')
		->and($group->getAppearance()->iconColor)->toBe('#ffffff')
		->and($group->getAppearance()->offsetX)->toBe(0)
		->and($group->getAppearance()->shadow)->toBe('none')
		->and($group->getRules()->uris)->toBe(['contact', 'blog/*'])
		->and($group->getRules()->delay)->toBe(3)
		->and($group->getRules()->startDate)->toBeNull()
		->and(array_map(fn($button) => $button->type, $buttons))->toBe(['email', 'share'])
		->and($buttons[0]->value)->toBe('hello@example.com')
		->and($buttons[0]->iconColor)->toBe('#ffffff')
		->and($buttons[0]->options)->toBe(['subject' => 'Hello', 'body' => ''])
		->and($buttons[1]->enabled)->toBeFalse()
		->and($buttons[1]->icon)->toBe('heart')
		->and($buttons[1]->options)->toBe(['feedback' => 'Sent']);
});

test('saves changes to a group, with its buttons in the order they were posted', function () {
	$group = createGroup(['buttons' => [
		['type' => 'phone', 'value' => '+43 1 234', 'label' => 'One'],
		['type' => 'phone', 'value' => '+43 1 235', 'label' => 'Two'],
		['type' => 'phone', 'value' => '+43 1 236', 'label' => 'Three'],
	]]);
	[$one, $two, $three] = $group->getButtons();

	postCpAction($this, 'fab-menu/groups/save', groupPost([
		'groupId' => (string)$group->id,
		'title' => 'Renamed',
		'enabled' => '',
		'buttons' => [
			// Three first, Two gone, One turned into an email button, and a new one last
			$three->id => ['id' => (string)$three->id, 'enabled' => '1', 'type' => 'phone', 'value' => '+43 1 236', 'label' => 'Three'],
			$one->id => ['id' => (string)$one->id, 'enabled' => '1', 'type' => 'email', 'value' => 'one@example.com', 'label' => 'One'],
			'new1' => ['enabled' => '1', 'type' => 'backToTop', 'label' => 'Up'],
		],
	]))->assertOk();

	$saved = plugin()->getGroups()->getGroupById($group->id);
	$buttons = $saved->getButtons();

	expect(plugin()->getGroups()->getAllGroups())->toHaveCount(1)
		->and($saved->title)->toBe('Renamed')
		->and($saved->enabled)->toBeFalse()
		->and($saved->uid)->toBe($group->uid)
		->and(array_map(fn($button) => $button->label, $buttons))->toBe(['Three', 'One', 'Up'])
		->and($buttons[0]->id)->toBe($three->id)
		->and($buttons[1]->id)->toBe($one->id)
		->and($buttons[1]->type)->toBe('email')
		->and($buttons[2]->id)->not->toBeIn([$one->id, $two->id, $three->id]);
});

test('saves a group whose buttons were all removed', function () {
	$group = createGroup();

	// The hidden field that is all the screen posts once the list is empty
	postCpAction($this, 'fab-menu/groups/save', groupPost(['groupId' => (string)$group->id, 'buttons' => '']))->assertOk();

	expect(plugin()->getGroups()->getGroupById($group->id)->getButtons())->toBe([]);
});

test('saves a group on the site it was edited on', function () {
	$siteId = Craft::$app->getSites()->getPrimarySite()->id;

	postCpAction($this, 'fab-menu/groups/save', groupPost(['siteId' => (string)$siteId]))->assertOk();

	expect(plugin()->getGroups()->getAllGroups()[0]->siteId)->toBe($siteId);
});

test('saves the date range and the hours a group keeps', function () {
	postCpAction($this, 'fab-menu/groups/save', groupPost(['rules' => [
		'startDate' => ['date' => '2026-12-01', 'time' => '08:00', 'timezone' => 'Europe/Vienna'],
		'endDate' => ['date' => '2026-12-24', 'time' => '18:00', 'timezone' => 'Europe/Vienna'],
		'scheduled' => '1',
		'days' => ['1', '6'],
		'timeFrom' => '08:00',
		'timeTo' => '12:30',
	]]))->assertOk();

	$rules = plugin()->getGroups()->getAllGroups()[0]->getRules();

	expect($rules->startDate->getTimestamp())->toBe((new DateTime('2026-12-01 08:00', new DateTimeZone('Europe/Vienna')))->getTimestamp())
		->and($rules->endDate->getTimestamp())->toBe((new DateTime('2026-12-24 18:00', new DateTimeZone('Europe/Vienna')))->getTimestamp())
		->and($rules->scheduled)->toBeTrue()
		->and($rules->days)->toBe([1, 6])
		->and($rules->timeTo)->toBe('12:30');
});

test('doesn’t save a group with errors, and says where they are', function () {
	$response = postCpAction($this, 'fab-menu/groups/save', groupPost([
		'title' => '',
		'appearance' => ['position' => 'outer-space', 'backgroundColor' => 'blue'],
		'rules' => ['uriMode' => 'include', 'uris' => ''],
		'buttons' => ['new1' => ['value' => 'call me']],
	]))->assertStatus(400);

	$data = jsonOf($response);

	expect(plugin()->getGroups()->getAllGroups())->toBe([])
		->and($data['message'])->toBe('Couldn’t save the group.')
		->and(array_keys($data['errors']))->toBe([
			'title',
			'appearance',
			'rules',
			'buttons',
			'appearance.position',
			'appearance.backgroundColor',
			'rules.uris',
			'buttons.0.value',
		])
		->and($data['errors']['buttons.0.value'])->toBe(['call me is not a phone number.']);
});

test('shows the screen again with what was posted when a group has errors', function () {
	$response = $this->actingAs(admin(...))
		->http('post', '/admin/fab-menu/groups/new')
		->withCsrfToken()
		->setBody(['action' => 'fab-menu/groups/save', ...groupPost([
			'title' => 'Kept as typed',
			'appearance' => ['triggerLabel' => 'Still here'],
			'buttons' => ['new1' => ['value' => '', 'label' => 'Unfinished']],
		])])
		->send();

	$response->assertOk()
		->assertSee('value="Kept as typed"')
		->assertSee('value="Still here"')
		->assertSee('value="Unfinished"')
		->assertSee('Some buttons have errors.')
		->assertSee('Phone number cannot be blank.');

	// The button with the error is open, so the error is there to see
	expect($response->content)->toContain('class="crfab-card has-errors"')
		->and(plugin()->getGroups()->getAllGroups())->toBe([]);
});

test('asks whether mobile follows desktop, with the place on mobile behind that switch', function () {
	$html = getCp($this, 'fab-menu/groups/new')->assertOk()->content;

	// On, unless a group says otherwise
	expect($html)->toMatch('/<button[^>]*id="appearance-mobileFollowsDesktop"[^>]*aria-checked="true"/')
		->toMatch('/<div id="appearance-mobile"[^>]*data-crfab-if="appearance\[mobileFollowsDesktop\]!=1"/')
		->toContain('name="appearance[mobilePosition]"')
		->toContain('name="appearance[mobileDirection]"')
		// A distance only where the position on mobile holds on to that edge
		->toMatch('/id="appearance-mobileOffsetX-field"[^>]*data-crfab-if="appearance\[mobilePosition\]=bottom-right\|bottom-left\|right\|left\|top-right\|top-left"/')
		->toMatch('/id="appearance-mobileOffsetY-field"[^>]*data-crfab-if="appearance\[mobilePosition\]=bottom-right\|bottom\|bottom-left\|top-right\|top\|top-left"/')
		// And the preview can be of either screen
		->toMatch('/<div id="crfab-preview-screens"[^>]*data-crfab-if="appearance\[mobileFollowsDesktop\]!=1"/')
		->toContain('data-crfab-screen="desktop"')
		->toContain('data-crfab-screen="mobile"');
});

test('puts the preview away behind a button under the group’s status', function () {
	$content = getCp($this, 'fab-menu/groups/new')->assertOk()->content;

	// Put away until it is asked for, with a button that says so and names the panel it shows
	expect($content)->toMatch('/<button type="button" id="crfab-preview-toggle"[^>]*aria-expanded="false"[^>]*aria-controls="crfab-preview-panel"[^>]*>\s*<span>Preview<\/span>/')
		->toMatch('/<div id="crfab-preview-panel"[^>]*aria-labelledby="crfab-preview-toggle"[^>]* hidden>/')
		// The script is told where the two are
		->toContain("previewToggle: '#crfab-preview-toggle'")
		->toContain("previewPanel: '#crfab-preview-panel'");

	// Under the box the group is switched on and off in, with what it shows inside the panel
	$status = strpos($content, 'id="enabled"');
	$toggle = strpos($content, 'id="crfab-preview-toggle"');
	$panel = strpos($content, 'id="crfab-preview-panel"');
	$stage = strpos($content, 'id="crfab-preview-stage"');
	$note = strpos($content, 'As the fields stand, saved or not.');

	expect($status)->toBeInt()
		->and($status)->toBeLessThan($toggle)
		->and($toggle)->toBeLessThan($panel)
		->and($panel)->toBeLessThan(strpos($content, 'id="crfab-preview-screens"'))
		->and($panel)->toBeLessThan($stage)
		->and($stage)->toBeLessThan($note);
});

test('draws the preview’s stage plain, and its panel over what is under it', function () {
	$css = file_get_contents(dirname((new ReflectionClass(ContentReactor\FabMenu\Web\Assets\Cp\CpAsset::class))->getFileName()) . '/dist/css/app.css');

	preg_match('/\.crfab-preview__stage\{[^}]*\}/', $css, $stage);
	preg_match('/\.crfab-preview__panel\{[^}]*\}/', $css, $panel);

	// No lines standing in for a page
	expect($stage[0] ?? '')->not->toBe('')
		->not->toContain('gradient')
		// Out of the flow, so it takes no room, and wider than the sidebar it hangs from
		->and($panel[0] ?? '')->toContain('position:absolute')
		->toContain('inset-inline:-16px')
		->and($css)->toContain('.crfab-preview__panel[hidden]{display:none}');
});

test('starts a group’s place on mobile out from its place on desktop', function () {
	$group = createGroup(['appearance' => ['position' => 'top-left', 'direction' => 'horizontal', 'offsetX' => 40, 'offsetY' => 48]]);

	$html = getCp($this, "fab-menu/groups/$group->id")->assertOk()->content;

	expect($html)->toMatch('/<select[^>]*name="appearance\[mobilePosition\]"[^>]*>.*?<option value="top-left" selected/s')
		->toMatch('/<select[^>]*name="appearance\[mobileDirection\]"[^>]*>.*?<option value="horizontal" selected/s')
		->toMatch('/<input[^>]*name="appearance\[mobileOffsetX\]"[^>]*value="40"/')
		->toMatch('/<input[^>]*name="appearance\[mobileOffsetY\]"[^>]*value="48"/');
});

test('shows the place a group has on mobile once it has one of its own', function () {
	$group = createGroup(['appearance' => [
		'position' => 'top-left',
		'mobileFollowsDesktop' => false,
		'mobilePosition' => 'bottom',
		'mobileDirection' => 'horizontal',
		'mobileOffsetY' => 10,
	]]);

	$html = getCp($this, "fab-menu/groups/$group->id")->assertOk()->content;

	expect($html)->toMatch('/<button[^>]*id="appearance-mobileFollowsDesktop"[^>]*aria-checked="false"/')
		->toMatch('/<select[^>]*name="appearance\[mobilePosition\]"[^>]*>.*?<option value="bottom" selected/s')
		->toMatch('/<select[^>]*name="appearance\[mobileDirection\]"[^>]*>.*?<option value="horizontal" selected/s')
		->toMatch('/<input[^>]*name="appearance\[mobileOffsetY\]"[^>]*value="10"/');
});

test('saves the place a group has on mobile', function () {
	postCpAction($this, 'fab-menu/groups/save', groupPost(['appearance' => [
		'position' => 'bottom-left',
		'mobileFollowsDesktop' => '',
		'mobilePosition' => 'top',
		'mobileDirection' => 'horizontal',
		'mobileOffsetX' => '8',
		'mobileOffsetY' => '12',
	]]))->assertOk();

	$appearance = plugin()->getGroups()->getAllGroups()[0]->getAppearance();

	expect($appearance->mobileFollowsDesktop)->toBeFalse()
		->and($appearance->hasMobilePlacement())->toBeTrue()
		->and($appearance->position)->toBe('bottom-left')
		->and($appearance->mobilePosition)->toBe('top')
		->and($appearance->mobileDirection)->toBe('horizontal')
		->and($appearance->mobileOffsetX)->toBe(8)
		->and($appearance->mobileOffsetY)->toBe(12);
});

test('doesn’t save a place on mobile that isn’t one', function () {
	$response = postCpAction($this, 'fab-menu/groups/save', groupPost(['appearance' => [
		'mobileFollowsDesktop' => '',
		'mobilePosition' => 'middle-left',
	]]))->assertStatus(400);

	expect(jsonOf($response)['errors'])->toHaveKey('appearance.mobilePosition')
		->and(plugin()->getGroups()->getAllGroups())->toBe([]);
});

test('previews one screen at a time: desktop, or mobile when asked', function () {
	$post = groupPost(['appearance' => [
		'layout' => 'stack',
		'position' => 'bottom-left',
		'direction' => 'vertical',
		'mobileFollowsDesktop' => '',
		'mobilePosition' => 'top',
		'mobileDirection' => 'horizontal',
	]]);

	$desktop = jsonOf(postCpAction($this, 'fab-menu/groups/preview', $post)->assertOk())['html'];
	$mobile = jsonOf(postCpAction($this, 'fab-menu/groups/preview', [...$post, 'previewScreen' => 'mobile'])->assertOk())['html'];

	expect($desktop)->toContain('crfab--bottom-left')
		->toContain('crfab--vertical')
		->not->toContain('crfab--top')
		->and($mobile)->toContain('crfab--top')
		->toContain('crfab--horizontal')
		->not->toContain('crfab--bottom-left');

	// In the plain classes either way: the stage is one screen, and no media query has a say on it
	foreach ([$desktop, $mobile] as $html) {
		expect($html)->not->toContain('crfab--d-')->not->toContain('crfab--m-');
	}
});

test('previews the desktop place on mobile for a group that follows desktop', function () {
	$post = groupPost(['appearance' => ['position' => 'bottom-left', 'mobilePosition' => 'top'], 'previewScreen' => 'mobile']);

	expect(jsonOf(postCpAction($this, 'fab-menu/groups/preview', $post)->assertOk())['html'])->toContain('crfab--bottom-left')
		->not->toContain('crfab--top');
});

test('has the animation designer on a group’s screen on Pro', function () {
	$html = getCp($this, 'fab-menu/groups/new')->assertOk()->content;

	// Every effect is there to choose
	foreach (['none', 'pulse', 'bounce', 'wiggle', 'shake', 'swing', 'tada', 'heartbeat', 'rubberband'] as $effect) {
		expect($html)->toMatch('/<option value="' . $effect . '"(?! disabled)/');
	}

	expect($html)->toMatch('/<div id="appearance-design"[^>]*data-crfab-if="appearance\[animation\]!=none"/')
		// Which buttons move is a question for a group that shows them all
		->toMatch('/id="appearance-animationTarget-field"[^>]*data-crfab-if="appearance\[layout\]=stack"/')
		->not->toContain('come with FAB Menu Pro');

	foreach (['animationTarget', 'animationDuration', 'animationStrength', 'animationPause', 'animationRuns', 'animationStart', 'animationWait', 'animationStopOnUse'] as $field) {
		expect($html)->toContain('name="appearance[' . $field . ']"');
	}
});

test('has three effects and a word about the designer on a group’s screen on Lite', function () {
	useEdition(Plugin::EDITION_LITE);

	$html = getCp($this, 'fab-menu/groups/new')->assertOk()->content;

	foreach (['none', 'pulse', 'bounce', 'wiggle'] as $effect) {
		expect($html)->toMatch('/<option value="' . $effect . '"(?! disabled)/');
	}

	// The others are there to see, and not to choose
	foreach (['shake' => 'Shake', 'swing' => 'Swing', 'tada' => 'Tada', 'heartbeat' => 'Heartbeat', 'rubberband' => 'Rubber band'] as $effect => $label) {
		expect($html)->toMatch('/<option value="' . $effect . '" disabled[^>]*>' . $label . ' \(Pro\)</');
	}

	expect($html)->toContain('More effects, and the designer for an animation’s speed, strength and rhythm, come with FAB Menu Pro.')
		->not->toContain('id="appearance-design"')
		->not->toContain('name="appearance[animationDuration]"')
		->not->toContain('This group’s animation was designed with FAB Menu Pro.');
});

test('shows a group’s design in the designer', function () {
	$group = createGroup(['appearance' => [
		'animation' => 'heartbeat',
		'animationTarget' => 'first',
		'animationDuration' => 0.6,
		'animationStrength' => 140,
		'animationPause' => 5,
		'animationRuns' => 3,
		'animationStart' => 'idle',
		'animationWait' => 20,
		'animationStopOnUse' => true,
	]]);

	$html = getCp($this, "fab-menu/groups/$group->id")->assertOk()->content;

	expect($html)->toMatch('/<select[^>]*name="appearance\[animation\]"[^>]*>.*?<option value="heartbeat" selected/s')
		->toMatch('/<select[^>]*name="appearance\[animationTarget\]"[^>]*>.*?<option value="first" selected/s')
		->toMatch('/<select[^>]*name="appearance\[animationStart\]"[^>]*>.*?<option value="idle" selected/s')
		->toMatch('/<input[^>]*name="appearance\[animationDuration\]"[^>]*value="0.6"/')
		->toMatch('/<input[^>]*name="appearance\[animationStrength\]"[^>]*value="140"/')
		->toMatch('/<input[^>]*name="appearance\[animationPause\]"[^>]*value="5"/')
		->toMatch('/<input[^>]*name="appearance\[animationRuns\]"[^>]*value="3"/')
		->toMatch('/<input[^>]*name="appearance\[animationWait\]"[^>]*value="20"/')
		->toMatch('/<button[^>]*id="appearance-animationStopOnUse"[^>]*aria-checked="true"/');
});

test('warns on Lite that a group’s animation from Pro isn’t played as designed', function () {
	$group = createGroup(['appearance' => ['animation' => 'tada', 'animationRuns' => 3]]);
	$warning = 'This group’s animation was designed with FAB Menu Pro. The design is kept, but FAB Menu Lite plays effects as they come, and none of those that come with FAB Menu Pro.';

	expect(getCp($this, "fab-menu/groups/$group->id")->assertOk()->content)->not->toContain($warning);

	useEdition(Plugin::EDITION_LITE);
	$html = getCp($this, "fab-menu/groups/$group->id")->assertOk()->content;

	// The effect it has is shown as the one it has, though it can’t be chosen
	expect($html)->toContain($warning)
		->toMatch('/<option value="tada" selected disabled[^>]*>Tada \(Pro\)</');
});

test('saves a group’s design on Pro', function () {
	postCpAction($this, 'fab-menu/groups/save', groupPost(['appearance' => [
		'animation' => 'swing',
		'animationTarget' => 'sequence',
		'animationDuration' => '1.4',
		'animationStrength' => '60',
		'animationPause' => '6.5',
		'animationRuns' => '2',
		'animationStart' => 'idle',
		'animationWait' => '15',
		'animationStopOnUse' => '1',
	]]))->assertOk();

	$appearance = plugin()->getGroups()->getAllGroups()[0]->getAppearance();

	expect($appearance->animation)->toBe('swing')
		->and($appearance->animationTarget)->toBe('sequence')
		->and($appearance->animationDuration)->toBe(1.4)
		->and($appearance->animationStrength)->toBe(60)
		->and($appearance->animationPause)->toBe(6.5)
		->and($appearance->animationRuns)->toBe(2)
		->and($appearance->animationStart)->toBe('idle')
		->and($appearance->animationWait)->toBe(15)
		->and($appearance->animationStopOnUse)->toBeTrue();
});

test('doesn’t save a design that is out of bounds', function () {
	$response = postCpAction($this, 'fab-menu/groups/save', groupPost(['appearance' => [
		'animation' => 'swing',
		'animationDuration' => '9',
	]]))->assertStatus(400);

	expect(jsonOf($response)['errors'])->toHaveKey('appearance.animationDuration')
		->and(plugin()->getGroups()->getAllGroups())->toBe([]);
});

test('takes neither a design nor an effect of Pro for a new group on Lite', function () {
	useEdition(Plugin::EDITION_LITE);

	postCpAction($this, 'fab-menu/groups/save', groupPost(['appearance' => [
		'animation' => 'tada',
		'animationDuration' => '0.5',
		'animationRuns' => '3',
		'animationStart' => 'idle',
	]]))->assertOk();

	$appearance = plugin()->getGroups()->getAllGroups()[0]->getAppearance();

	expect($appearance->animation)->toBe('none')
		->and($appearance->animationDuration)->toBe(1.0)
		->and($appearance->animationRuns)->toBe(0)
		->and($appearance->animationStart)->toBe('shown')
		->and($appearance->hasProAnimation())->toBeFalse();
});

test('keeps the design a group has from Pro when the group is saved on Lite', function () {
	$group = createGroup(['appearance' => ['animation' => 'tada', 'animationRuns' => 3, 'animationPause' => 6]]);

	useEdition(Plugin::EDITION_LITE);

	// The screen of Lite has no fields for the design, and its select doesn’t post an effect it can’t choose
	$post = groupPost(['groupId' => (string)$group->id, 'title' => 'Renamed']);
	unset($post['appearance']['animation']);

	foreach (ContentReactor\FabMenu\Models\Appearance::DESIGN as $attribute) {
		unset($post['appearance'][$attribute]);
	}

	postCpAction($this, 'fab-menu/groups/save', $post)->assertOk();

	$saved = plugin()->getGroups()->getGroupById($group->id);

	expect($saved->title)->toBe('Renamed')
		->and($saved->getAppearance()->animation)->toBe('tada')
		->and($saved->getAppearance()->animationRuns)->toBe(3)
		->and($saved->getAppearance()->animationPause)->toBe(6.0);
});

test('lets Lite swap an effect of Pro for one of its own, and keeps the rest of the design', function () {
	$group = createGroup(['appearance' => ['animation' => 'tada', 'animationRuns' => 3]]);

	useEdition(Plugin::EDITION_LITE);

	postCpAction($this, 'fab-menu/groups/save', groupPost([
		'groupId' => (string)$group->id,
		'appearance' => ['animation' => 'pulse', 'animationRuns' => '9'],
	]))->assertOk();

	$appearance = plugin()->getGroups()->getGroupById($group->id)->getAppearance();

	expect($appearance->animation)->toBe('pulse')
		->and($appearance->animationRuns)->toBe(3);
});

test('previews an animation right away, whatever it waits for on the site', function () {
	$post = groupPost(['appearance' => [
		'animation' => 'tada',
		'animationStart' => 'idle',
		'animationWait' => '45',
		'animationRuns' => '2',
	]]);

	$html = jsonOf(postCpAction($this, 'fab-menu/groups/preview', $post)->assertOk())['html'];

	preg_match('/data-crfab-config=(["\'])(.*?)\1/s', $html, $match);
	$config = json_decode(html_entity_decode($match[2], ENT_QUOTES), true);

	expect($html)->toContain('crfab--tada')
		->and($config['attention'])->toMatchArray(['start' => 'shown', 'wait' => 0, 'runs' => 2]);
});

test('offers the effects a project registered on both editions, ahead of the ones Lite can’t reach', function () {
	registerFlip();

	$options = static function (string $html): array {
		preg_match('/<select[^>]*name="appearance\[animation\]"[^>]*>(.*?)<\/select>/s', $html, $select);
		preg_match_all('/<option value="([^"]+)"( selected)?( disabled)?[^>]*>([^<]*)</', $select[1], $found, PREG_SET_ORDER);

		return array_map(static fn(array $option): string => $option[1] . ($option[3] !== '' ? ' (off)' : ''), $found);
	};

	expect($options(getCp($this, 'fab-menu/groups/new')->assertOk()->content))
		->toBe(['none', 'pulse', 'bounce', 'wiggle', 'shake', 'swing', 'tada', 'heartbeat', 'rubberband', 'flip']);

	useEdition(Plugin::EDITION_LITE);
	$html = getCp($this, 'fab-menu/groups/new')->assertOk()->content;

	expect($options($html))
		->toBe(['none', 'pulse', 'bounce', 'wiggle', 'flip', 'shake (off)', 'swing (off)', 'tada (off)', 'heartbeat (off)', 'rubberband (off)'])
		->and($html)->toContain('>Flip</option>')
		->not->toContain('Flip (Pro)');
});

test('saves an effect a project registered on Lite, without a design for it', function () {
	registerFlip();
	useEdition(Plugin::EDITION_LITE);

	postCpAction($this, 'fab-menu/groups/save', groupPost(['appearance' => [
		'animation' => 'flip',
		'animationDuration' => '0.5',
		'animationRuns' => '3',
	]]))->assertOk();

	$appearance = plugin()->getGroups()->getAllGroups()[0]->getAppearance();

	expect($appearance->animation)->toBe('flip')
		->and($appearance->animationDuration)->toBe(1.0)
		->and($appearance->animationRuns)->toBe(0)
		// One of Lite's own, as far as its screen goes: nothing to warn about
		->and($appearance->hasProAnimation())->toBeFalse();
});

test('saves an effect a project registered with its design on Pro', function () {
	registerFlip();

	postCpAction($this, 'fab-menu/groups/save', groupPost(['appearance' => [
		'animation' => 'flip',
		'animationDuration' => '0.5',
		'animationRuns' => '3',
	]]))->assertOk();

	$appearance = plugin()->getGroups()->getAllGroups()[0]->getAppearance();

	expect($appearance->animation)->toBe('flip')
		->and($appearance->animationDuration)->toBe(0.5)
		->and($appearance->animationRuns)->toBe(3);
});

test('doesn’t save an effect nobody registered', function () {
	$response = postCpAction($this, 'fab-menu/groups/save', groupPost(['appearance' => ['animation' => 'flip']]))->assertStatus(400);

	expect(jsonOf($response)['errors'])->toHaveKey('appearance.animation');
});

test('previews an effect a project registered with the keyframes it comes with', function () {
	registerFlip();

	$html = jsonOf(postCpAction($this, 'fab-menu/groups/preview', groupPost(['appearance' => ['animation' => 'flip']]))->assertOk())['html'];

	// The control panel has no page of the site's to get them from
	expect($html)->toStartWith('<style>@keyframes crfab-flip { to { transform: rotateY(360deg); } }</style>')
		->toContain('--crfab-anim-name: crfab-flip;');

	// And nothing but the markup for an effect of the plugin's own, or for a group with nothing to show
	$own = jsonOf(postCpAction($this, 'fab-menu/groups/preview', groupPost(['appearance' => ['animation' => 'bounce']]))->assertOk())['html'];
	$empty = jsonOf(postCpAction($this, 'fab-menu/groups/preview', groupPost(['appearance' => ['animation' => 'flip'], 'buttons' => []]))->assertOk())['html'];

	expect($own)->not->toContain('<style')
		->and(trim($empty))->toBe('');
});

test('refuses to save over a group that doesn’t exist', function () {
	$this->withExceptionHandling();

	postCpAction($this, 'fab-menu/groups/save', groupPost(['groupId' => '999999']))->assertStatus(400);

	expect(plugin()->getGroups()->getAllGroups())->toBe([]);
});

test('deletes a group', function () {
	$group = createGroup();
	$keep = createGroup(['title' => 'Keep']);

	postCpAction($this, 'fab-menu/groups/delete', ['id' => (string)$group->id])->assertOk();

	expect(array_map(fn($group) => $group->id, plugin()->getGroups()->getAllGroups()))->toBe([$keep->id]);
});

test('says so when there is no group to delete', function () {
	postCpAction($this, 'fab-menu/groups/delete', ['id' => '999999'])->assertStatus(400);
});

test('sorts the groups the way the list was dragged', function () {
	$first = createGroup(['title' => 'First']);
	$second = createGroup(['title' => 'Second']);

	postCpAction($this, 'fab-menu/groups/reorder', ['ids' => json_encode([$second->id, $first->id])])->assertOk();

	expect(array_map(fn($group) => $group->title, plugin()->getGroups()->getAllGroups()))->toBe(['Second', 'First']);
});

test('refuses a list of groups that isn’t one', function () {
	$this->withExceptionHandling();

	postCpAction($this, 'fab-menu/groups/reorder', ['ids' => '"nope"'])->assertStatus(400);
});

test('hands the screen the fields of a new button', function () {
	$data = jsonOf(postCpAction($this, 'fab-menu/groups/button-html', ['key' => 'new7'])->assertOk());

	expect($data)->toHaveKeys(['html', 'headHtml', 'bodyHtml'])
		->and($data['html'])->toContain('class="crfab-card" data-key="new7"')
		->and($data['html'])->toContain('name="buttons[new7][type]"')
		->and($data['html'])->toContain('name="buttons[new7][value]"')
		->and($data['html'])->toContain('name="buttons[new7][options][url][newTab]"')
		->and($data['html'])->toContain('id="buttons-new7-label"')
		// A new button isn't one that's stored
		->and($data['html'])->not->toContain('name="buttons[new7][id]"')
		// The scripts of the fields that have any: the color inputs and the switches
		->and($data['bodyHtml'])->toContain('Craft.ColorInput');
});

test('gives a button a handle to drag it by, which the script has Garnish take', function () {
	$html = jsonOf(postCpAction($this, 'fab-menu/groups/button-html', ['key' => 'new7'])->assertOk())['html'];
	$js = file_get_contents(dirname((new ReflectionClass(ContentReactor\FabMenu\Web\Assets\Cp\CpAsset::class))->getFileName()) . '/dist/js/app.js');

	// The handle is a button, for the arrow keys. Left to itself, Garnish drags by anything but a button
	expect($html)->toMatch('/<button type="button" class="crfab-card__move move icon"/')
		->and($js)->toMatch('/handle:"\.crfab-card__move",ignoreHandleSelector:null/');
});

test('hands the screen the fields of the action a button was just given, with what was filled in', function () {
	$group = createGroup(['buttons' => [['type' => 'phone', 'value' => '+43 660 1234567', 'label' => 'Reach us']]]);
	$button = $group->getButtons()[0];

	$html = jsonOf(postCpAction($this, 'fab-menu/groups/button-html', [
		'key' => (string)$button->id,
		'buttons' => [$button->id => [
			'id' => (string)$button->id,
			'enabled' => '1',
			'type' => 'whatsapp',
			'value' => '+43 660 1234567',
			'label' => 'Reach us',
			'icon' => 'heart',
			'backgroundColor' => '128c7e',
			'iconColor' => '',
		]],
	])->assertOk())['html'];

	expect($html)->toContain('name="buttons[' . $button->id . '][id]" value="' . $button->id . '"')
		->and($html)->toMatch('/<option value="whatsapp" selected/')
		->and($html)->toContain('name="buttons[' . $button->id . '][options][whatsapp][message]"')
		->and($html)->toContain('value="+43 660 1234567"')
		->and($html)->toContain('value="Reach us"')
		->and($html)->toContain('value="128c7e"')
		->and($html)->toMatch('/<input type="radio"[^>]*value="heart"[^>]* checked/')
		// Nothing was saved by asking
		->and(plugin()->getGroups()->getGroupById($group->id)->getButtons()[0]->type)->toBe('phone');
});

test('refuses button keys that could break out of a field name', function (string $key) {
	$this->withExceptionHandling();

	postCpAction($this, 'fab-menu/groups/button-html', ['key' => $key])->assertStatus(400);
})->with(['', 'a]"><script>', 'new 1', 'a[b]']);

test('previews a group that isn’t saved', function () {
	$html = jsonOf(postCpAction($this, 'fab-menu/groups/preview', groupPost([
		'appearance' => ['position' => 'top-left', 'backgroundColor' => '128c7e'],
		// What the group waits for on the site is nothing the preview waits for
		'rules' => ['delay' => '30', 'scrollPercent' => '80', 'scheduled' => '1', 'audience' => 'loggedIn', 'uriMode' => 'include', 'uris' => 'nowhere'],
		'buttons' => [
			'new1' => ['type' => 'phone', 'value' => '+43 1 234', 'label' => 'Call us'],
			'new2' => ['enabled' => '1', 'type' => 'email', 'value' => 'hello@example.com', 'label' => 'Write to us'],
			// Unfinished buttons are left out rather than failing the preview
			'new3' => ['enabled' => '1', 'type' => 'whatsapp', 'value' => '', 'label' => 'Not yet'],
		],
	]))->assertOk())['html'];

	expect($html)->toContain('crfab--top-left')
		->and($html)->toContain('--crfab-bg: #128c7e;')
		->and($html)->toContain('crfab-trigger')
		->and(substr_count($html, 'crfab__item"'))->toBe(2)
		->and($html)->not->toContain('Not yet')
		->and($html)->not->toMatch('/<div[^>]* hidden/')
		->and($html)->not->toContain('"delay"')
		->and(plugin()->getGroups()->getAllGroups())->toBe([]);
});

test('previews changes to a group without saving them', function () {
	$group = createGroup(['title' => 'Stored', 'buttons' => [['type' => 'phone', 'value' => '+43 1 234', 'label' => 'Stored label']]]);
	$button = $group->getButtons()[0];

	$html = jsonOf(postCpAction($this, 'fab-menu/groups/preview', groupPost([
		'groupId' => (string)$group->id,
		'buttons' => [$button->id => ['id' => (string)$button->id, 'enabled' => '1', 'type' => 'phone', 'value' => '+43 1 234', 'label' => 'Changed label']],
	]))->assertOk())['html'];

	expect($html)->toContain('Changed label')
		->and($html)->toContain('data-crfab="' . $group->uid . '"')
		->and(plugin()->getGroups()->getGroupById($group->id)->getButtons()[0]->label)->toBe('Stored label');
});

test('previews nothing for a group with nothing to show', function () {
	$data = jsonOf(postCpAction($this, 'fab-menu/groups/preview', groupPost(['buttons' => ['new1' => ['value' => '']]]))->assertOk());

	expect($data['html'])->toBe('');
});

test('only takes posts for what changes something', function (string $action) {
	$this->withExceptionHandling();

	$this->actingAs(admin(...))
		->http('get', '/admin/actions/' . $action)
		->addHeader('Accept', 'application/json')
		->send()
		->assertStatus(405);
})->with([
	'fab-menu/groups/save',
	'fab-menu/groups/delete',
	'fab-menu/groups/reorder',
	'fab-menu/groups/button-html',
	'fab-menu/groups/preview',
]);

test('sends guests to the login screen', function () {
	$this->withExceptionHandling();

	$this->get('/admin/fab-menu')->assertRedirect();
});

test('keeps out users who may use the control panel, but not the plugin', function () {
	$this->withExceptionHandling();

	$edition = Craft::$app->getEdition();
	Craft::$app->setEdition(CmsEdition::Pro);

	try {
		$user = UserFactory::factory()->create();
		Craft::$app->getUserPermissions()->saveUserPermissions($user->id, ['accessCp']);

		$this->actingAs(fn() => $user)->get('/admin/fab-menu')->assertForbidden();
		$this->actingAs(fn() => $user)
			->http('post', '/admin')
			->withCsrfToken()
			->setBody(['action' => 'fab-menu/groups/save', ...groupPost()])
			->addHeader('Accept', 'application/json')
			->send()
			->assertForbidden();

		expect(plugin()->getGroups()->getAllGroups())->toBe([]);

		// The permission Craft adds for the plugin's section is all it takes
		Craft::$app->getUserPermissions()->saveUserPermissions($user->id, ['accessCp', Plugin::PERMISSION_ACCESS]);

		$this->actingAs(fn() => $user)->get('/admin/fab-menu')->assertOk();
	} finally {
		Craft::$app->setEdition($edition);
	}
});

test('edits a group on each of its sites, with what it says there', function () {
	[$primary, $german] = outletSites();
	$group = createGroup(['title' => 'Contact']);

	$de = groupOnSite($group, $german);
	$de->title = 'Kontakt';
	$de->getButtons()[0]->label = 'Anrufen';
	expect(plugin()->getGroups()->saveGroup($de))->toBeTrue();

	$html = getCp($this, "fab-menu/groups/$group->id?site=$german->handle")->assertOk()->content;

	expect($html)->toContain('value="Kontakt"')
		->toContain('value="Anrufen"')
		->toContain('name="siteId" value="' . $german->id . '"')
		->not->toContain('value="Contact"')
		// The Sites tab, with what the group picks and how its fields differ by site
		->toContain('href="#sites"')
		->toContain('name="siteTargeting[allSites]"')
		->toContain('name="siteTargeting[siteGroups][]"')
		->toContain('name="siteTargeting[languages][]"')
		->toContain('name="siteTargeting[sites][]"')
		->toContain('name="textTranslationMethod"')
		->toContain('name="valueTranslationMethod"')
		// Its status on this site, and the language indicator on the fields that differ by site
		->toContain('name="enabledForSite"')
		->toContain('aria-label="This field is translated for each language."')
		// And the menu of the sites it's on
		->toContain("site=$primary->handle")
		->toContain('site=outletDe');
});

test('shows the screen of a group on a site it’s on', function () {
	[$primary, $german] = outletSites();
	$group = createGroup(['siteTargeting' => ['allSites' => false, 'sites' => [$german->uid]]]);

	$response = getCp($this, "fab-menu/groups/$group->id?site=$primary->handle")->assertRedirect();

	expect($response->headers->get('location'))->toContain("fab-menu/groups/$group->id")
		->toContain("site=$german->handle");
});

test('saves what a group says on the site it was edited on', function () {
	[$primary, $german, $outletEn, $outletDe] = outletSites();
	$group = createGroup(['title' => 'Contact']);
	$button = $group->getButtons()[0];

	postCpAction($this, 'fab-menu/groups/save', groupPost([
		'groupId' => (string)$group->id,
		'siteId' => (string)$german->id,
		'title' => 'Kontakt',
		'enabledForSite' => '1',
		'siteTargeting' => ['allSites' => '1', 'siteGroups' => '', 'languages' => '', 'sites' => ''],
		'textTranslationMethod' => 'language',
		'valueTranslationMethod' => 'siteGroup',
		'buttons' => [
			$button->id => ['id' => (string)$button->id, 'enabled' => '1', 'type' => 'phone', 'value' => '+49 30 123 45 67', 'label' => 'Anrufen'],
		],
	]))->assertOk();

	$says = function(Craft\models\Site $site) use ($group): array {
		$on = groupOnSite($group, $site);

		return [$on->title, $on->getButtons()[0]->label, $on->getButtons()[0]->value];
	};

	expect($says($german))->toBe(['Kontakt', 'Anrufen', '+49 30 123 45 67'])
		// The same language
		->and($says($outletDe))->toBe(['Kontakt', 'Anrufen', '+43 1 234 56 78'])
		// The same site group
		->and($says($primary))->toBe(['Contact', 'Call us', '+49 30 123 45 67'])
		->and($says($outletEn))->toBe(['Contact', 'Call us', '+43 1 234 56 78'])
		->and(groupOnSite($group, $outletEn)->valueTranslationMethod)->toBe('siteGroup');
});

test('marks the fields of a new button that differ by site, the way the group has them', function () {
	$single = jsonOf(postCpAction($this, 'fab-menu/groups/button-html', ['key' => 'new7'])->assertOk())['html'];

	outletSites();

	$html = jsonOf(postCpAction($this, 'fab-menu/groups/button-html', [
		'key' => 'new7',
		'textTranslationMethod' => 'siteGroup',
		'valueTranslationMethod' => 'site',
		'buttons' => ['new7' => ['type' => 'email']],
	])->assertOk())['html'];

	$byDefault = jsonOf(postCpAction($this, 'fab-menu/groups/button-html', [
		'key' => 'new8',
		'buttons' => ['new8' => ['type' => 'email']],
	])->assertOk())['html'];

	// A site that's the only one has no fields that differ by site
	expect($single)->not->toContain('t9n-indicator')
		->and($html)->toContain('aria-label="This field is translated for each site group."')
		->toContain('aria-label="This field is translated for each site."')
		// A group that hasn't said otherwise has both for each site
		->and($byDefault)->toContain('aria-label="This field is translated for each site."')
		->not->toContain('aria-label="This field is translated for each site group."')
		->not->toContain('aria-label="This field is translated for each language."');
});

test('offers the shadow, the outline and a way of its own for each button’s label', function () {
	$group = createGroup([
		'appearance' => ['shadow' => 'small', 'shadowColor' => '#1e3a8a', 'outlineWidth' => 2, 'outlineColor' => '#f59e0b'],
		'buttons' => [['type' => 'phone', 'value' => '+43 1 234', 'labelMode' => 'never', 'outlineColor' => '#ff0000']],
	]);
	$id = $group->getButtons()[0]->id;

	$html = getCp($this, "fab-menu/groups/$group->id")->assertOk()->content;

	expect($html)->toContain('name="appearance[shadow]"')
		->toMatch('/<option value="small" selected/')
		->toContain('value="1e3a8a"')
		->toContain('name="appearance[outlineWidth]"')
		->toContain('value="f59e0b"')
		// The colors show only where there is a shadow or an outline to color
		->toContain('data-crfab-if="appearance[shadow]!=none"')
		->toContain('data-crfab-if="appearance[outlineWidth]!=0"')
		->toContain("name=\"buttons[$id][labelMode]\"")
		->toMatch('/<option value="never" selected/')
		->toContain('As the group shows them')
		->toContain("name=\"buttons[$id][outlineColor]\"")
		->toContain('value="ff0000"');
});

test('saves the shadow, the outline and the way each button shows its label', function () {
	postCpAction($this, 'fab-menu/groups/save', groupPost([
		'appearance' => ['shadow' => 'large', 'shadowColor' => '1E3A8A', 'outlineWidth' => '4', 'outlineColor' => 'F59E0B'],
		'buttons' => [
			'new1' => ['labelMode' => 'always', 'outlineColor' => 'FF0000'],
			'new2' => ['enabled' => '1', 'type' => 'backToTop', 'label' => 'Up', 'labelMode' => '', 'outlineColor' => ''],
		],
	]))->assertOk();

	$group = plugin()->getGroups()->getAllGroups()[0];
	$appearance = $group->getAppearance();
	[$phone, $up] = $group->getButtons();

	expect([$appearance->shadow, $appearance->shadowColor, $appearance->outlineWidth, $appearance->outlineColor])
		->toBe(['large', '#1e3a8a', 4, '#f59e0b'])
		->and([$phone->labelMode, $phone->outlineColor])->toBe(['always', '#ff0000'])
		->and([$up->labelMode, $up->outlineColor])->toBe(['', '']);
});

test('saves a group only on a site the user may edit, the primary one included when no site is posted', function () {
	$this->withExceptionHandling();

	[, $german] = outletSites();

	onCraftPro(function () use ($german) {
		$user = UserFactory::factory()->create();
		Craft::$app->getUserPermissions()->saveUserPermissions($user->id, [
			'accessCp',
			Plugin::PERMISSION_ACCESS,
			"editSite:$german->uid",
		]);
		$post = fn(array $body) => $this->actingAs(fn() => $user)
			->http('post', '/admin')
			->withCsrfToken()
			->setBody(['action' => 'fab-menu/groups/save', ...groupPost($body)])
			->addHeader('Accept', 'application/json')
			->send();

		// groupPost() posts no site
		$post([])->assertForbidden();
		expect(plugin()->getGroups()->getAllGroups())->toBe([]);

		$post(['siteId' => (string)$german->id])->assertOk();
		expect(plugin()->getGroups()->getAllGroups($german->id))->toHaveCount(1);
	});
});

test('deletes a group only for a user who may edit every site it’s on', function () {
	$this->withExceptionHandling();

	[$primary, $german, $outletEn] = outletSites();
	$theirs = createGroup(['title' => 'Theirs', 'siteId' => $german->id, 'siteTargeting' => ['allSites' => false, 'sites' => [$german->uid]]]);
	$shared = createGroup(['title' => 'Shared', 'siteTargeting' => ['allSites' => false, 'sites' => [$primary->uid, $german->uid]]]);
	$elsewhere = createGroup(['title' => 'Elsewhere', 'siteId' => $outletEn->id, 'siteTargeting' => ['allSites' => false, 'sites' => [$outletEn->uid]]]);

	onCraftPro(function () use ($german, $theirs, $shared, $elsewhere) {
		$user = createEditor($german);

		expect($theirs->canDelete($user))->toBeTrue()
			->and($shared->canDelete($user))->toBeFalse()
			->and($elsewhere->canDelete($user))->toBeFalse()
			->and($elsewhere->canDelete(admin()))->toBeTrue();

		// The list has a delete button only where it would work
		$html = getCpAs($this, $user, 'fab-menu')->assertOk()->content;
		preg_match_all('/"id":(\d+),"title":[^}]*"_showDelete":(true|false)/', $html, $rows);
		expect(array_combine($rows[1], $rows[2]))->toBe([$theirs->id => 'true', $shared->id => 'false', $elsewhere->id => 'false']);

		postCpActionAs($this, $user, 'fab-menu/groups/delete', ['id' => $shared->id])->assertForbidden();
		postCpActionAs($this, $user, 'fab-menu/groups/delete', ['id' => $elsewhere->id])->assertForbidden();
		postCpActionAs($this, $user, 'fab-menu/groups/delete', ['id' => $theirs->id])->assertOk();

		expect(array_keys(plugin()->getGroups()->getAllGroups()))->toHaveCount(2);
	});

	forgetSites();
	postCpAction($this, 'fab-menu/groups/delete', ['id' => $elsewhere->id])->assertOk();
});

test('leaves the sites a user may not edit as a group picks them', function () {
	$this->withExceptionHandling();

	[$primary, $german, $outletEn, $outletDe, $outlet] = outletSites();
	$group = createGroup(['siteTargeting' => ['allSites' => false, 'siteGroups' => [$outlet->uid], 'sites' => [$primary->uid, $german->uid]]]);
	$everywhere = createGroup(['title' => 'Everywhere']);

	onCraftPro(function () use ($primary, $german, $outletEn, $outletDe, $outlet, $group, $everywhere) {
		$user = createEditor($german, $outletDe);
		$save = fn(Group $group, array $targeting) => postCpActionAs($this, $user, 'fab-menu/groups/save', groupPost([
			'groupId' => $group->id,
			'siteId' => (string)$german->id,
			'siteTargeting' => $targeting,
		]))->assertOk();

		// Everything they may not change is left as it was: all sites on, a site group and a site unticked, a site ticked
		$save($group, ['allSites' => '1', 'siteGroups' => '', 'languages' => '', 'sites' => [$german->uid, $outletEn->uid]]);
		$targeting = groupOnSite($group, $german)->getSiteTargeting();

		expect($targeting->allSites)->toBeFalse()
			->and($targeting->siteGroups)->toBe([$outlet->uid])
			->and($targeting->languages)->toBe([])
			->and($targeting->sites)->toBe([$primary->uid, $german->uid]);

		// Both German sites are theirs, so the language is too
		$save($group, ['allSites' => '', 'siteGroups' => '', 'languages' => ['de', $primary->language], 'sites' => '']);
		$targeting = groupOnSite($group, $german)->getSiteTargeting();

		expect($targeting->siteGroups)->toBe([$outlet->uid])
			->and($targeting->languages)->toBe(['de'])
			->and($targeting->sites)->toBe([$primary->uid]);

		$save($everywhere, ['allSites' => '', 'siteGroups' => '', 'languages' => '', 'sites' => [$german->uid]]);
		expect(groupOnSite($everywhere, $german)->getSiteTargeting()->allSites)->toBeTrue();
	});
});

test('changes how texts and values are shared only for a user who may edit every site of the group', function () {
	$this->withExceptionHandling();

	[$primary, $german] = outletSites();
	$config = ['textTranslationMethod' => 'site', 'valueTranslationMethod' => 'site'];
	$shared = createGroup([...$config, 'title' => 'Shared']);
	$theirs = createGroup([...$config, 'title' => 'Theirs', 'siteId' => $german->id, 'siteTargeting' => ['allSites' => false, 'sites' => [$german->uid]]]);

	onCraftPro(function () use ($primary, $german, $shared, $theirs) {
		$user = createEditor($german);

		foreach ([$shared, $theirs] as $group) {
			postCpActionAs($this, $user, 'fab-menu/groups/save', groupPost([
				'groupId' => $group->id,
				'siteId' => (string)$german->id,
				'title' => 'Geändert',
				'textTranslationMethod' => 'none',
				'valueTranslationMethod' => 'none',
			]))->assertOk();
		}

		$saved = groupOnSite($shared, $german);

		expect([$saved->title, $saved->textTranslationMethod, $saved->valueTranslationMethod])->toBe(['Geändert', 'site', 'site'])
			->and(groupOnSite($shared, $primary)->title)->toBe('Shared')
			->and(groupOnSite($theirs, $german)->textTranslationMethod)->toBe('none');
	});
});

test('starts a new group out on the site it’s made on, for a user who may not edit them all', function () {
	[$primary, $german] = outletSites();

	onCraftPro(function () use ($german) {
		$user = createEditor($german);

		postCpActionAs($this, $user, 'fab-menu/groups/save', groupPost([
			'siteId' => (string)$german->id,
			'siteTargeting' => ['allSites' => '1', 'siteGroups' => '', 'languages' => '', 'sites' => [$german->uid]],
		]))->assertOk();

		$group = array_values(plugin()->getGroups()->getAllGroups($german->id))[0];

		expect(storedSiteIds($group))->toBe(idsOf($german));
	});

	// Craft remembers which sites the user before may edit
	forgetSites();

	expect(getCp($this, 'fab-menu/groups/new')->assertOk()->content)
		->toMatch('/<button[^>]*id="siteTargeting-allSites"[^>]*aria-checked="true"/');
});

test('disables what a user may not change on the Sites tab', function () {
	[$primary, $german] = outletSites();
	$group = createGroup(['textTranslationMethod' => 'language']);

	onCraftPro(function () use ($primary, $german, $group) {
		$html = getCpAs($this, createEditor($german), "fab-menu/groups/$group->id?site=$german->handle")->assertOk()->content;
		$box = fn(string $uid): string => preg_match('/<input type="checkbox"[^>]*value="' . $uid . '"[^>]*>/', $html, $match) ? $match[0] : '';

		expect($box($primary->uid))->toContain('disabled')
			->and($box($german->uid))->not->toBe('')->not->toContain('disabled')
			->and($html)->toMatch('/<select[^>]*name="textTranslationMethod"[^>]*disabled/')
			// What the script goes by, as disabled fields have no value for it
			->toContain('<input type="hidden" name="siteTargeting[allSites]" value="1">')
			->toContain('<input type="hidden" name="textTranslationMethod" value="language">')
			->toContain('You can only change the sites you have permission to edit.');
	});

	forgetSites();

	expect(getCp($this, "fab-menu/groups/$group->id")->assertOk()->content)
		->not->toContain('You can only change the sites you have permission to edit.')
		->not->toContain('<input type="hidden" name="textTranslationMethod"');
});
