<?php
declare(strict_types=1);

use ContentReactor\FabMenu\Elements\Group;
use ContentReactor\FabMenu\Jobs\ApplySiteChanges;
use ContentReactor\FabMenu\migrations\Install;
use ContentReactor\FabMenu\Models\Button;
use ContentReactor\FabMenu\Web\Twig\Variable;
use craft\db\{
	Query,
	Table,
};
use craft\events\{
	DeleteSiteEvent,
	SiteEvent,
};
use craft\helpers\Db;
use craft\models\Site;
use craft\services\Sites;
use yii\base\Event;
use yii\queue\{
	PushEvent,
	Queue,
};

/**
 * Saves a group the way its edit screen does, and has it fail the test with its errors when it doesn't save.
 */
function saveOnSite(Group $group): void
{
	expect(plugin()->getGroups()->saveGroup($group))->toBeTrue(json_encode([
		$group->getErrors(),
		$group->getSiteTargeting()->getErrors(),
		array_map(fn(Button $button) => $button->getErrors(), $group->getButtons()),
	]));
}

test('puts a group on every site', function () {
	[$primary, $german, $outletEn, $outletDe] = outletSites();
	$group = createGroup();

	expect(storedSiteIds($group))->toBe(idsOf($primary, $german, $outletEn, $outletDe))
		->and($group->siteId)->toBe($primary->id)
		->and($group->getSiteTargeting()->describe())->toBe('All sites');
});

test('puts a group on the sites it picks, by site group, language or site', function () {
	[$primary, $german, $outletEn, $outletDe, $outlet] = outletSites();

	$byGroup = createGroup(['siteTargeting' => ['allSites' => false, 'siteGroups' => [$outlet->uid]]]);
	$byLanguage = createGroup(['siteTargeting' => ['allSites' => false, 'languages' => ['de']]]);
	$bySite = createGroup(['siteTargeting' => ['allSites' => false, 'sites' => [$german->uid]]]);
	$mixed = createGroup(['siteTargeting' => ['allSites' => false, 'siteGroups' => [$outlet->uid], 'languages' => ['de'], 'sites' => [$primary->uid]]]);

	expect(storedSiteIds($byGroup))->toBe(idsOf($outletEn, $outletDe))
		->and(storedSiteIds($byLanguage))->toBe(idsOf($german, $outletDe))
		->and(storedSiteIds($bySite))->toBe(idsOf($german))
		->and(storedSiteIds($mixed))->toBe(idsOf($primary, $german, $outletEn, $outletDe))
		// A new group that isn't on the site it was made on starts out on the first site it is on
		->and($byGroup->siteId)->toBe($outletEn->id)
		->and($byLanguage->siteId)->toBe($german->id)
		// And the list says what each one picked
		->and($byGroup->getSiteTargeting()->describe())->toBe('Outlet')
		->and($bySite->getSiteTargeting()->describe())->toBe('Deutschland')
		->and($mixed->getSiteTargeting()->describe())->toBe('Outlet, German, ' . $primary->getUiLabel());
});

test('keeps what a new group says and does to the site it’s saved on, unless it says otherwise', function () {
	[$primary, $german, $outletEn, $outletDe] = outletSites();
	$new = new Group();
	$group = createGroup([
		'title' => 'Contact',
		'textTranslationMethod' => $new->textTranslationMethod,
		'valueTranslationMethod' => $new->valueTranslationMethod,
		'buttons' => [['type' => 'phone', 'value' => '+43 1 234 56 78', 'label' => 'Call us']],
	]);

	$de = groupOnSite($group, $german);
	$de->title = 'Kontakt';
	$phone = $de->getButtons()[0];
	$phone->label = 'Anrufen';
	$phone->value = '+49 30 123 45 67';
	saveOnSite($de);

	$says = function(Site $site) use ($group): array {
		$on = groupOnSite($group, $site);

		return [$on->title, $on->getButtons()[0]->label, $on->getButtons()[0]->value];
	};

	expect([$new->textTranslationMethod, $new->valueTranslationMethod])->toBe(['site', 'site'])
		->and($says($german))->toBe(['Kontakt', 'Anrufen', '+49 30 123 45 67'])
		// Not even the site in the same language
		->and($says($outletDe))->toBe(['Contact', 'Call us', '+43 1 234 56 78'])
		->and($says($primary))->toBe(['Contact', 'Call us', '+43 1 234 56 78'])
		->and($says($outletEn))->toBe(['Contact', 'Call us', '+43 1 234 56 78']);
});

test('shares what a group says with the sites in its language, and what its buttons do with every site', function () {
	[$primary, $german, $outletEn, $outletDe] = outletSites();
	$group = createGroup([
		'title' => 'Contact',
		'appearance' => ['triggerLabel' => 'Contact us'],
		'buttons' => [['type' => 'email', 'value' => 'hello@example.com', 'label' => 'Write to us', 'options' => ['subject' => 'Hello']]],
	]);

	$de = groupOnSite($group, $german);
	$de->title = 'Kontakt';
	$de->getAppearance()->triggerLabel = 'Kontaktieren Sie uns';
	$email = $de->getButtons()[0];
	$email->label = 'Schreiben Sie uns';
	$email->options['subject'] = 'Hallo';
	$email->value = 'hallo@example.com';
	saveOnSite($de);

	$says = function(Site $site) use ($group): array {
		$on = groupOnSite($group, $site);
		$button = $on->getButtons()[0];

		return [$on->title, $on->getAppearance()->triggerLabel, $button->label, $button->options['subject'] ?? null, $button->value];
	};

	expect($says($german))->toBe(['Kontakt', 'Kontaktieren Sie uns', 'Schreiben Sie uns', 'Hallo', 'hallo@example.com'])
		->and($says($outletDe))->toBe(['Kontakt', 'Kontaktieren Sie uns', 'Schreiben Sie uns', 'Hallo', 'hallo@example.com'])
		->and($says($primary))->toBe(['Contact', 'Contact us', 'Write to us', 'Hello', 'hallo@example.com'])
		->and($says($outletEn))->toBe(['Contact', 'Contact us', 'Write to us', 'Hello', 'hallo@example.com']);
});

test('shares what the buttons do within a site group, when the group says so', function () {
	[$primary, $german, $outletEn, $outletDe] = outletSites();
	$group = createGroup(['valueTranslationMethod' => 'siteGroup']);

	$outlet = groupOnSite($group, $outletDe);
	$outlet->getButtons()[0]->value = '+43 1 999 99 99';
	saveOnSite($outlet);

	$value = fn(Site $site): string => groupOnSite($group, $site)->getButtons()[0]->value;

	expect($value($outletDe))->toBe('+43 1 999 99 99')
		->and($value($outletEn))->toBe('+43 1 999 99 99')
		->and($value($primary))->toBe('+43 1 234 56 78')
		->and($value($german))->toBe('+43 1 234 56 78');
});

test('keeps what a button does to each site, when the group says so', function () {
	[$primary, $german, $outletEn] = outletSites();
	$group = createGroup(['valueTranslationMethod' => 'site']);

	$de = groupOnSite($group, $german);
	$de->getButtons()[0]->value = '+49 30 123 45 67';
	saveOnSite($de);

	$value = fn(Site $site): string => groupOnSite($group, $site)->getButtons()[0]->value;

	expect($value($german))->toBe('+49 30 123 45 67')
		->and($value($primary))->toBe('+43 1 234 56 78')
		->and($value($outletEn))->toBe('+43 1 234 56 78');
});

test('says the same on every site when its texts aren’t translated', function () {
	$sites = outletSites();
	$group = createGroup(['textTranslationMethod' => 'none']);

	$de = groupOnSite($group, $sites[1]);
	$de->title = 'Kontakt';
	$de->getButtons()[0]->label = 'Anrufen';
	saveOnSite($de);

	foreach (array_slice($sites, 0, 4) as $site) {
		$on = groupOnSite($group, $site);

		expect($on->title)->toBe('Kontakt')
			->and($on->getButtons()[0]->label)->toBe('Anrufen');
	}
});

test('keeps what each site says when what they share changes', function () {
	[$primary, $german] = outletSites();
	$group = createGroup(['buttons' => [
		['type' => 'phone', 'value' => '+43 1 234 56 78', 'label' => 'Call us'],
		['type' => 'email', 'value' => 'hello@example.com', 'label' => 'Write to us'],
	]]);

	$de = groupOnSite($group, $german);
	$de->title = 'Kontakt';
	$de->getButtons()[0]->label = 'Anrufen';
	$de->getButtons()[1]->label = 'Schreiben';
	saveOnSite($de);

	// On the primary site: another place, other pages, the email button gone and a new one last
	$en = groupOnSite($group, $primary);
	$en->getAppearance()->position = 'top-left';
	$en->getRules()->setAttributes(['uriMode' => 'include', 'uris' => 'contact']);
	$en->getButtons()[0]->labelMode = 'always';
	$en->getButtons()[0]->outlineColor = '#ff0000';
	$en->setButtons([$en->getButtons()[0], new Button(['type' => 'backToTop', 'label' => 'Up'])]);
	saveOnSite($en);

	$de = groupOnSite($group, $german);

	expect($de->title)->toBe('Kontakt')
		->and($de->getAppearance()->position)->toBe('top-left')
		->and($de->getRules()->uris)->toBe(['contact'])
		->and(array_map(fn(Button $button) => $button->type, $de->getButtons()))->toBe(['phone', 'backToTop'])
		// A button the site hasn't had yet starts out with what the site it was added on says
		->and(array_map(fn(Button $button) => $button->label, $de->getButtons()))->toBe(['Anrufen', 'Up'])
		// How a button looks is the same everywhere
		->and([$de->getButtons()[0]->labelMode, $de->getButtons()[0]->outlineColor])->toBe(['always', '#ff0000'])
		->and(groupOnSite($group, $primary)->title)->toBe('Contact');
});

test('starts a button over on the other sites when it does something else', function () {
	[$primary, $german] = outletSites();
	$group = createGroup(['buttons' => [['type' => 'email', 'value' => 'hello@example.com', 'label' => 'Write to us']]]);

	$de = groupOnSite($group, $german);
	$de->getButtons()[0]->label = 'Schreiben Sie uns';
	saveOnSite($de);

	$en = groupOnSite($group, $primary);
	$button = $en->getButtons()[0];
	$button->type = 'phone';
	$button->value = '+43 1 234 56 78';
	$button->label = 'Call us';
	saveOnSite($en);

	$button = groupOnSite($group, $german)->getButtons()[0];

	expect($button->type)->toBe('phone')
		->and($button->label)->toBe('Call us')
		->and($button->value)->toBe('+43 1 234 56 78');
});

test('lets a site switch a group off for itself', function () {
	[$primary, $german] = outletSites();
	$group = createGroup();

	$de = groupOnSite($group, $german);
	$de->setEnabledForSite(false);
	saveOnSite($de);

	// Saving it on another site leaves that as it is
	$en = groupOnSite($group, $primary);
	$en->title = 'Contact us';
	saveOnSite($en);

	$titles = fn(Site $site): array => array_map(fn(Group $group) => $group->title, plugin()->getGroups()->getEnabledGroups($site->id));
	$visibility = plugin()->getVisibility();

	expect($titles($primary))->toBe(['Contact us'])
		->and($titles($german))->toBe([])
		->and($visibility->getVisibleGroups(context(siteId: $primary->id)))->toHaveCount(1)
		->and($visibility->getVisibleGroups(context(siteId: $german->id)))->toBe([])
		->and(groupOnSite($group, $german)->getEnabledForSite())->toBeFalse();
});

test('takes a group off the sites it no longer picks, along with what it says there', function () {
	[$primary, $german, $outletEn] = outletSites();
	$group = createGroup();

	$en = groupOnSite($group, $primary);
	$en->getSiteTargeting()->setAttributes(['allSites' => false, 'languages' => [$primary->language]]);
	saveOnSite($en);

	expect(storedSiteIds($group))->toBe(idsOf($primary, $outletEn))
		->and(storedSiteIds($group, Install::GROUPS_SITES))->toBe(idsOf($primary, $outletEn))
		->and(storedSiteIds($group, Install::BUTTONS_SITES))->toBe(idsOf($primary, $outletEn))
		->and(groupOnSite($group, $german))->toBeNull();
});

test('doesn’t take a group off the site it’s edited on', function () {
	[$primary, $german] = outletSites();
	$group = createGroup();

	$de = groupOnSite($group, $german);
	$de->getSiteTargeting()->setAttributes(['allSites' => false, 'languages' => [$primary->language]]);

	expect(plugin()->getGroups()->saveGroup($de))->toBeFalse()
		->and($de->getFirstError('siteTargeting'))->toBe('The site settings have errors.')
		->and($de->getSiteTargeting()->getFirstError('sites'))->toBe('The group stays on Deutschland while it’s edited there. To take it off, edit it on one of the sites it stays on.')
		->and(storedSiteIds($group))->toHaveCount(4);
});

test('prints a group on the sites it is on, with what it says there', function () {
	[$primary, $german, $outletEn] = outletSites();
	$group = createGroup(['siteTargeting' => ['allSites' => false, 'siteGroups' => [$primary->getGroup()->uid]]]);

	$de = groupOnSite($group, $german);
	$de->getButtons()[0]->label = 'Anrufen';
	saveOnSite($de);

	$sites = Craft::$app->getSites();
	$current = $sites->getCurrentSite();
	$variable = new Variable();
	$print = function(Site $site) use ($sites, $variable, $group): string {
		$sites->setCurrentSite($site);
		plugin()->getGroups()->reset();

		return (string)$variable->renderGroup($group->id);
	};

	try {
		expect($print($german))->toContain('Anrufen')
			->and($print($primary))->toContain('Call us')
			->and($print($outletEn))->toBe('');
	} finally {
		$sites->setCurrentSite($current);
	}
});

test('puts groups on a site that joins what they pick', function () {
	[$primary, $german, $outletEn, $outletDe, $outlet] = outletSites();
	$everywhere = createGroup(['title' => 'Everywhere']);
	$byLanguage = createGroup(['title' => 'Kontakt', 'siteTargeting' => ['allSites' => false, 'languages' => ['de']]]);
	$byGroup = createGroup(['title' => 'Outlet', 'siteTargeting' => ['allSites' => false, 'siteGroups' => [$outlet->uid]]]);

	$de = groupOnSite($byLanguage, $german);
	$de->getButtons()[0]->label = 'Anrufen';
	saveOnSite($de);

	$austria = createSite('oesterreich', 'de', name: 'Österreich');
	$outletFr = createSite('outletFr', 'fr', $outlet, 'Outlet FR');
	plugin()->getGroups()->applySiteChanges();

	expect(storedSiteIds($everywhere))->toBe(idsOf($primary, $german, $outletEn, $outletDe, $austria, $outletFr))
		->and(storedSiteIds($byLanguage))->toBe(idsOf($german, $outletDe, $austria))
		->and(storedSiteIds($byGroup))->toBe(idsOf($outletEn, $outletDe, $outletFr))
		// With what the group says on the site it was saved from
		->and(groupOnSite($byLanguage, $austria)->title)->toBe('Kontakt')
		->and(groupOnSite($byLanguage, $austria)->getButtons()[0]->label)->toBe('Anrufen');
});

test('starts a site that joins out with the texts and values it shares, not the ones of the site saved from', function () {
	[$primary, $german, $outletEn, $outletDe, $outlet] = outletSites();
	$group = createGroup(['title' => 'Contact', 'valueTranslationMethod' => 'siteGroup', 'appearance' => ['triggerLabel' => 'Reach us']]);

	$de = groupOnSite($group, $german);
	$de->title = 'Kontakt';
	$de->getAppearance()->triggerLabel = 'Kontakt aufnehmen';
	$de->getButtons()[0]->label = 'Anrufen';
	saveOnSite($de);

	$en = groupOnSite($group, $outletEn);
	$en->getButtons()[0]->value = '+43 1 999';
	saveOnSite($en);

	// German like Deutschland, and in the outlet's site group: its texts are the one's, its values the other's
	$new = createSite('outletAt', 'de', $outlet, 'Outlet AT');
	plugin()->getGroups()->applySiteChanges();

	$at = groupOnSite($group, $new);

	expect($at->title)->toBe('Kontakt')
		->and($at->getAppearance()->triggerLabel)->toBe('Kontakt aufnehmen')
		->and($at->getButtons()[0]->label)->toBe('Anrufen')
		->and($at->getButtons()[0]->value)->toBe('+43 1 999');

	// So saving something else there changes nothing of what the others say
	$at->getAppearance()->offsetX = 40;
	saveOnSite($at);

	expect(groupOnSite($group, $german)->title)->toBe('Kontakt')
		->and(groupOnSite($group, $german)->getButtons()[0]->label)->toBe('Anrufen')
		->and(groupOnSite($group, $german)->getAppearance()->offsetX)->toBe(40)
		->and(groupOnSite($group, $outletEn)->getButtons()[0]->value)->toBe('+43 1 999')
		->and(groupOnSite($group, $primary)->title)->toBe('Contact');
});

test('starts a site a group is put on out with the texts it shares, and with new buttons as they were saved', function () {
	[$primary, $german, , $outletDe] = outletSites();
	$group = createGroup(['siteTargeting' => ['allSites' => false, 'sites' => [$primary->uid, $german->uid]]]);

	$de = groupOnSite($group, $german);
	$de->title = 'Kontakt';
	$de->getButtons()[0]->label = 'Anrufen';
	saveOnSite($de);

	$en = groupOnSite($group, $primary);
	$en->getSiteTargeting()->setAttributes(['sites' => [$primary->uid, $german->uid, $outletDe->uid]]);
	$en->setButtons([...$en->getButtons(), new Button(['type' => 'email', 'value' => 'office@example.com', 'label' => 'Write to us'])]);
	saveOnSite($en);

	$new = groupOnSite($group, $outletDe);

	expect($new->title)->toBe('Kontakt')
		->and(array_map(fn(Button $button) => $button->label, $new->getButtons()))->toBe(['Anrufen', 'Write to us']);
});

test('starts a site that shares its texts with none out with what the site saved from says', function (string $method) {
	[$primary, $german] = outletSites();
	$group = createGroup(['title' => 'Contact', 'textTranslationMethod' => $method]);

	$de = groupOnSite($group, $german);
	$de->title = 'Kontakt';
	saveOnSite($de);

	$french = createSite('france', 'fr', createSiteGroup('France'), 'France');
	plugin()->getGroups()->applySiteChanges();

	// By site group, Deutschland and the primary site share theirs, so what the latter says is what counts
	expect(groupOnSite($group, $french)->title)->toBe(groupOnSite($group, $primary)->title);
})->with(['language', 'siteGroup', 'site']);

test('takes groups off a site that leaves what they pick, and deletes the ones whose sites are all gone', function () {
	[$primary, $german, $outletEn, $outletDe, $outlet] = outletSites();
	$onlyThere = createGroup(['title' => 'Only there', 'siteTargeting' => ['allSites' => false, 'sites' => [$outletDe->uid]]]);
	$byLanguage = createGroup(['title' => 'German', 'siteTargeting' => ['allSites' => false, 'languages' => ['de']]]);
	$byGroup = createGroup(['title' => 'Outlet', 'siteTargeting' => ['allSites' => false, 'siteGroups' => [$outlet->uid]]]);

	// The outlet's German site is deleted, the way Craft deletes one, and Deutschland joins the outlet
	Craft::$app->getDb()->createCommand()->softDelete(Table::SITES, ['id' => $outletDe->id])->execute();
	Db::update(Table::SITES, ['groupId' => $outlet->id], ['id' => $german->id]);
	forgetSites();
	plugin()->getGroups()->applySiteChanges();

	expect(Group::find()->id($onlyThere->id)->site('*')->status(null)->exists())->toBeFalse()
		->and((new Query())->from(Table::ELEMENTS)->where(['id' => $onlyThere->id])->exists())->toBeFalse()
		->and(storedSiteIds($byLanguage))->toBe(idsOf($german))
		->and(storedSiteIds($byGroup))->toBe(idsOf($german, $outletEn))
		->and(plugin()->getGroups()->getAllGroups())->toHaveCount(2);
});

test('leaves a group whose picks no site matches any more as it is, and shows it nowhere', function () {
	[$primary, $german, $outletEn, $outletDe] = outletSites();
	$group = createGroup(['title' => 'German', 'siteTargeting' => ['allSites' => false, 'languages' => ['de']]]);

	// Both German sites take another language
	Db::update(Table::SITES, ['language' => 'de-AT'], ['id' => [$german->id, $outletDe->id]]);
	forgetSites();
	plugin()->getGroups()->applySiteChanges();

	expect(storedSiteIds($group))->toBe(idsOf($german, $outletDe))
		->and(plugin()->getVisibility()->getVisibleGroups(context(siteId: $german->id)))->toBe([])
		->and(plugin()->getVisibility()->getVisibleGroups(context(siteId: $primary->id)))->toBe([]);

	// Until its picks are fixed, which is what it says when it's saved
	$de = groupOnSite($group, $german);

	expect(plugin()->getGroups()->saveGroup($de))->toBeFalse()
		->and($de->getSiteTargeting()->getFirstError('sites'))->toBe('None of the sites picked exist any more.');

	$de->getSiteTargeting()->setAttributes(['languages' => ['de-AT']]);
	saveOnSite($de);

	expect(storedSiteIds($group))->toBe(idsOf($german, $outletDe))
		->and(plugin()->getVisibility()->getVisibleGroups(context(siteId: $german->id)))->toHaveCount(1);
});

test('updates the groups when a site is saved or deleted', function () {
	$pushed = [];
	$handler = function(PushEvent $event) use (&$pushed): void {
		$pushed[] = $event->job;
	};
	Event::on(Queue::class, Queue::EVENT_AFTER_PUSH, $handler);

	try {
		$site = Craft::$app->getSites()->getPrimarySite();
		Craft::$app->getSites()->trigger(Sites::EVENT_AFTER_SAVE_SITE, new SiteEvent(['site' => $site, 'isNew' => false]));
		Craft::$app->getSites()->trigger(Sites::EVENT_AFTER_DELETE_SITE, new DeleteSiteEvent(['site' => $site]));
	} finally {
		Event::off(Queue::class, Queue::EVENT_AFTER_PUSH, $handler);
	}

	expect($pushed)->toHaveCount(2)
		->and($pushed[0])->toBeInstanceOf(ApplySiteChanges::class)
		->and($pushed[0]->getDescription())->toBe('Updating the sites of the FAB Menu groups');
});

test('keeps a new group that isn’t valid on the site it’s edited on, and moves it to its sites once it is', function () {
	[, $german, $outlet] = outletSites();
	$group = makeGroup(['siteId' => $german->id, 'siteTargeting' => ['allSites' => false]]);

	expect(plugin()->getGroups()->saveGroup($group))->toBeFalse()
		->and($group->siteId)->toBe($german->id);

	$group->setSiteTargeting(['allSites' => false, 'sites' => [$outlet->uid]]);

	expect(plugin()->getGroups()->saveGroup($group))->toBeTrue()
		->and($group->siteId)->toBe($outlet->id)
		->and(storedSiteIds($group))->toBe([$outlet->id]);
});
