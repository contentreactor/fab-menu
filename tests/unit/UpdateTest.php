<?php
declare(strict_types=1);

use ContentReactor\FabMenu\Elements\Group;
use ContentReactor\FabMenu\migrations\m261218_100000_groups_as_elements;
use ContentReactor\FabMenu\Plugin;
use craft\db\Query;
use craft\services\Plugins;

/**
 * Runs something with Craft's record of the plugin's schema version set to the one given, the way Craft has it while
 * an update's migrations run: the one of the version the plugin is updated from.
 */
function withStoredSchemaVersion(?string $schemaVersion, callable $run): mixed
{
	$plugins = Craft::$app->getPlugins();
	$property = new ReflectionProperty(Plugins::class, '_storedPluginInfo');
	$stored = $property->getValue($plugins);
	$property->setValue($plugins, [
		...$stored,
		Plugin::HANDLE => [...$stored[Plugin::HANDLE], 'schemaVersion' => $schemaVersion],
	]);

	try {
		return $run();
	} finally {
		$property->setValue($plugins, $stored);
	}
}

test('makes groups elements only on an update from 1.1 or 1.0, which have the schema version 1.0.0', function () {
	$isUpdate = fn(?string $schemaVersion): bool => withStoredSchemaVersion(
		$schemaVersion,
		m261218_100000_groups_as_elements::isUpdateFromBefore(...),
	);

	expect($isUpdate('1.0.0'))->toBeTrue()
		->and($isUpdate('1.2.0'))->toBeFalse()
		->and($isUpdate('1.3.0'))->toBeFalse()
		->and($isUpdate(null))->toBeFalse();
});

test('leaves the groups of an install of 1.2 as they are', function () {
	$group = createGroup(['title' => 'Kept']);

	expect((new m261218_100000_groups_as_elements())->safeUp())->toBeTrue()
		->and(Group::find()->id($group->id)->status(null)->one()?->title)->toBe('Kept')
		->and(Craft::$app->getDb()->tableExists('{{%fabmenu_groups_1_1}}'))->toBeFalse();
});

test('leaves groups that are elements already as they are, whatever schema version Craft has on record', function () {
	$group = createGroup(['title' => 'Kept']);
	$buttons = (new Query())->from('{{%fabmenu_buttons}}')->count();

	expect(withStoredSchemaVersion('1.0.0', fn(): bool => (new m261218_100000_groups_as_elements())->safeUp()))->toBeTrue()
		->and(Group::find()->id($group->id)->status(null)->one()?->title)->toBe('Kept')
		->and((new Query())->from('{{%fabmenu_buttons}}')->count())->toBe($buttons)
		->and(Craft::$app->getDb()->tableExists('{{%fabmenu_groups_1_1}}'))->toBeFalse();
});
