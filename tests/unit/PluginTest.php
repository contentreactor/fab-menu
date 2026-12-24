<?php
declare(strict_types=1);

use ContentReactor\FabMenu\migrations\Install;
use ContentReactor\FabMenu\Models\Settings;
use ContentReactor\FabMenu\Plugin;
use ContentReactor\FabMenu\Services\{
	Actions,
	Frontend,
	Groups,
	Icons,
	Visibility,
};
use ContentReactor\FabMenu\Web\Twig\Variable;
use craft\helpers\UrlHelper;
use craft\web\twig\variables\CraftVariable;

test('is installed in the test application', function () {
	expect(Craft::$app->getPlugins()->isPluginInstalled(Plugin::HANDLE))->toBeTrue()
		->and(plugin())->toBeInstanceOf(Plugin::class)
		->and(plugin()->getSettings())->toBeInstanceOf(Settings::class);
});

test('has its services', function () {
	expect(plugin()->getActions())->toBeInstanceOf(Actions::class)
		->and(plugin()->getFrontend())->toBeInstanceOf(Frontend::class)
		->and(plugin()->getGroups())->toBeInstanceOf(Groups::class)
		->and(plugin()->getIcons())->toBeInstanceOf(Icons::class)
		->and(plugin()->getVisibility())->toBeInstanceOf(Visibility::class);
});

test('creates its tables', function () {
	$db = Craft::$app->getDb();

	expect($db->tableExists(Install::GROUPS))->toBeTrue()
		->and($db->tableExists(Install::GROUPS_SITES))->toBeTrue()
		->and($db->tableExists(Install::BUTTONS))->toBeTrue()
		->and($db->tableExists(Install::BUTTONS_SITES))->toBeTrue();
});

test('is what composer.json says it is', function () {
	$manifest = json_decode(file_get_contents(dirname(__DIR__, 2) . '/composer.json'), true);

	expect($manifest['type'])->toBe('craft-plugin')
		->and($manifest['extra']['handle'])->toBe(Plugin::HANDLE)
		->and($manifest['extra']['class'])->toBe(Plugin::class)
		->and($manifest['extra']['name'])->toBe(plugin()->name)
		->and(plugin()->schemaVersion)->toMatch('/^\d+\.\d+\.\d+$/');
});

test('has a control panel section and a settings screen', function () {
	expect(plugin()->hasCpSection)->toBeTrue()
		->and(plugin()->hasCpSettings)->toBeTrue()
		->and(plugin()->getCpNavItem()['url'])->toBe(Plugin::HANDLE);
});

test('has an icon, and one for the navigation that is nothing but its shapes', function () {
	$base = plugin()->getBasePath();
	$mask = $base . DIRECTORY_SEPARATOR . 'icon-mask.svg';

	// Craft shows its own icon for a plugin whose icon it can't tell is an SVG
	expect(craft\helpers\FileHelper::isSvg($base . DIRECTORY_SEPARATOR . 'icon.svg'))->toBeTrue()
		->and(craft\helpers\FileHelper::isSvg($mask))->toBeTrue()
		->and(plugin()->getCpNavItem()['icon'])->toBe($mask);

	// In the navigation every shape is painted in the color of the text beside it, and strokes are dropped:
	// a backdrop would come out as a block, and a color or a line would say something Craft doesn't draw
	expect(file_get_contents($mask))->toContain('<path')
		->not->toMatch('/<rect\b/')
		->not->toMatch('/\b(fill|stroke|style)=/');
});

test('routes its control panel URLs to the groups controller', function () {
	$rules = require dirname(__DIR__, 2) . '/src/Config/CpRoutes.php';

	expect($rules)->toMatchArray([
		'fab-menu' => 'fab-menu/groups/index',
		'fab-menu/groups/new' => 'fab-menu/groups/edit',
		'fab-menu/groups/<groupId:\d+>' => 'fab-menu/groups/edit',
	]);
});

test('is available to templates as craft.fabMenu', function () {
	expect((new CraftVariable())->get('fabMenu'))->toBeInstanceOf(Variable::class);
});

test('prints the groups from a template', function () {
	createGroup();

	$html = Craft::$app->getView()->renderString('{{ craft.fabMenu.render() }}');

	expect($html)->toContain('class="crfab ')
		->and($html)->toContain('href="tel:+4312345678"');
});

test('prints one group from a template, by ID or by UID', function () {
	$group = createGroup();
	createGroup(['title' => 'Another']);

	$byId = Craft::$app->getView()->renderString('{{ craft.fabMenu.renderGroup(id) }}', ['id' => $group->id]);
	$byUid = Craft::$app->getView()->renderString('{{ craft.fabMenu.renderGroup(uid) }}', ['uid' => $group->uid]);

	expect(substr_count($byId, 'data-crfab='))->toBe(1)
		->and($byId)->toContain('data-crfab="' . $group->uid . '"')
		->and($byUid)->toContain('data-crfab="' . $group->uid . '"');
});

test('prints nothing for a group that doesn’t exist', function () {
	expect(Craft::$app->getView()->renderString('{{ craft.fabMenu.renderGroup(999999) }}'))->toBe('');
});

test('links groups to their edit screens', function () {
	$group = createGroup();

	expect($group->getCpEditUrl())->toBe(UrlHelper::cpUrl('fab-menu/groups/' . $group->id))
		->and(makeGroup()->getCpEditUrl())->toBeNull();
});
