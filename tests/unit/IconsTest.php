<?php
declare(strict_types=1);

use ContentReactor\FabMenu\Events\RegisterIconsEvent;
use ContentReactor\FabMenu\Services\Icons;
use yii\base\Event;

test('comes with icons, in alphabetical order', function () {
	$handles = plugin()->getIcons()->getHandles();
	$sorted = $handles;
	sort($sorted);

	expect($handles)->toBe($sorted)
		->and($handles)->toContain('phone', 'mail', 'chat', 'whatsapp', 'arrow-up', 'close')
		->and(count($handles))->toBeGreaterThan(30);
});

test('draws every icon with the color of the button it’s on', function () {
	$icons = plugin()->getIcons();

	foreach ($icons->getHandles() as $handle) {
		$svg = $icons->getSvg($handle);

		expect($svg)->toStartWith('<svg ')
			->and($svg)->toEndWith('</svg>')
			->and($svg)->toContain('viewBox="0 0 24 24"')
			->and($svg)->toContain('currentColor')
			// Decoration, as the button's label is what names it
			->and($svg)->toContain('aria-hidden="true"')
			->and($svg)->toContain('focusable="false"')
			->and($svg)->not->toMatch('/<script|\son\w+=/i');
	}
});

test('names icons after their files', function () {
	expect(plugin()->getIcons()->getLabel('arrow-up'))->toBe('Arrow Up')
		->and(plugin()->getIcons()->getLabel('phone'))->toBe('Phone');
});

test('has nothing for icons that don’t exist', function () {
	expect(plugin()->getIcons()->hasIcon('unicorn'))->toBeFalse()
		->and(plugin()->getIcons()->getSvg('unicorn'))->toBeNull();
});

test('lets other plugins add icons as markup or as files', function () {
	$file = Craft::$app->getPath()->getTempPath() . '/crfab-test-icon.svg';
	file_put_contents($file, '<?xml version="1.0"?><!-- a comment --><svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" class="big" viewBox="0 0 24 24"><path d="M1 1h22"/></svg>');
	Craft::setAlias('@crfabTest', dirname($file));

	Event::on(Icons::class, Icons::EVENT_REGISTER_ICONS, function (RegisterIconsEvent $event): void {
		$event->icons['brand'] = '<svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/></svg>';
		$event->icons['from-file'] = '@crfabTest/crfab-test-icon.svg';
		$event->icons['missing-file'] = '@crfabTest/nothing-here.svg';
		unset($event->icons['gift']);
	});

	$icons = plugin()->getIcons();

	expect($icons->hasIcon('brand'))->toBeTrue()
		->and($icons->getSvg('brand'))->toBe('<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="10"/></svg>')
		// Sized by the button, so the file's own size and class go
		->and($icons->getSvg('from-file'))->toBe('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M1 1h22"/></svg>')
		->and($icons->getSvg('missing-file'))->toBeNull()
		->and($icons->hasIcon('gift'))->toBeFalse();

	unlink($file);
});

/**
 * Gives the plugin a folder with two icons of the project's own in it, for the length of a test.
 */
function iconFolder(): string
{
	$folder = Craft::$app->getPath()->getTempPath() . '/crfab-icons-' . bin2hex(random_bytes(4));
	mkdir($folder);
	file_put_contents("$folder/Ticket_Stub.svg", '<svg xmlns="http://www.w3.org/2000/svg" width="32" height="32" viewBox="0 0 24 24"><path d="M2 9h20" stroke="currentColor"/></svg>');
	file_put_contents("$folder/anchor.svg", '<svg viewBox="0 0 24 24"><circle cx="12" cy="5" r="3" stroke="currentColor"/></svg>');
	file_put_contents("$folder/readme.txt", 'Not an icon.');

	return $folder;
}

test('adds the SVG files of the folder the settings name, ahead of its own', function () {
	$folder = iconFolder();
	plugin()->getSettings()->iconsPath = $folder;
	$icons = plugin()->getIcons();
	$handles = $icons->getHandles();

	try {
		// Named after their files, in the lowercase words handles are made of
		expect(array_slice($handles, 0, 3))->toBe(['anchor', 'ticket-stub', 'arrow-up'])
			->and($icons->getLabel('ticket-stub'))->toBe('Ticket Stub')
			->and($icons->getSvg('ticket-stub'))->toBe('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M2 9h20" stroke="currentColor"/></svg>')
			->and($icons->hasIcon('readme'))->toBeFalse()
			->and($handles)->toContain('phone', 'mail');
	} finally {
		array_map('unlink', glob("$folder/*"));
		rmdir($folder);
	}
});

/**
 * Empties and removes a folder a test made.
 */
function removeIconFolder(string $folder): void
{
	array_map('unlink', glob("$folder/*") ?: []);
	rmdir($folder);
}

test('lets a project’s icon take the place of one the plugin comes with', function () {
	$own = count(plugin()->getIcons()->getHandles());
	plugin()->set('icons', Icons::class);

	$folder = iconFolder();
	file_put_contents("$folder/phone.svg", '<svg viewBox="0 0 24 24"><rect width="24" height="24" fill="currentColor"/></svg>');
	plugin()->getSettings()->iconsPath = $folder;
	$icons = plugin()->getIcons();

	try {
		// Two of its own that are new, and one in the place of the plugin's
		expect($icons->getHandles())->toHaveCount($own + 2)
			->and(array_slice($icons->getHandles(), 0, 3))->toBe(['anchor', 'phone', 'ticket-stub'])
			->and($icons->getSvg('phone'))->toContain('<rect ');
	} finally {
		removeIconFolder($folder);
	}
});

test('gives code the last word on the icons, the project’s own included', function () {
	$folder = iconFolder();
	plugin()->getSettings()->iconsPath = $folder;

	Event::on(Icons::class, Icons::EVENT_REGISTER_ICONS, function (RegisterIconsEvent $event): void {
		expect(array_key_first($event->icons))->toBe('anchor');

		unset($event->icons['anchor']);
	});

	try {
		expect(plugin()->getIcons()->hasIcon('anchor'))->toBeFalse()
			->and(plugin()->getIcons()->hasIcon('ticket-stub'))->toBeTrue();
	} finally {
		removeIconFolder($folder);
	}
});

test('lets buttons and main buttons wear a project’s own icon', function () {
	$folder = iconFolder();
	plugin()->getSettings()->iconsPath = $folder;

	try {
		$group = createGroup([
			'appearance' => ['triggerIcon' => 'ticket-stub'],
			'buttons' => [
				['type' => 'url', 'value' => 'https://example.com/tickets', 'label' => 'Tickets', 'icon' => 'ticket-stub'],
				['type' => 'phone', 'value' => '+43 1 234 56 78'],
			],
		]);

		expect($group->getAppearance()->triggerIcon)->toBe('ticket-stub')
			->and($group->getButtons()[0]->getIconHandle())->toBe('ticket-stub')
			->and(substr_count(plugin()->getFrontend()->renderGroup($group), '<path d="M2 9h20" stroke="currentColor"'))->toBe(2);
	} finally {
		removeIconFolder($folder);
	}
});

test('has no icons typed into the settings: a project’s own come from its folder', function () {
	$settings = plugin()->getSettings();

	// What a project config still holds from a version that had them is passed over, the way Craft hands it in
	$settings->setAttributes(['icons' => [['handle' => 'ticket', 'svg' => '<svg viewBox="0 0 24 24"></svg>']]], false);

	expect($settings->attributes())->not->toContain('icons')
		->and(plugin()->getIcons()->hasIcon('ticket'))->toBeFalse();
});

test('falls back to the action’s icon for buttons whose own is gone', function () {
	$group = makeGroup(['buttons' => [
		['type' => 'phone', 'value' => '+43 1 234', 'icon' => 'heart'],
		['type' => 'phone', 'value' => '+43 1 234', 'icon' => 'unicorn'],
		['type' => 'phone', 'value' => '+43 1 234'],
	]]);

	expect(array_map(fn($button) => $button->getIconHandle(), $group->getButtons()))->toBe(['heart', 'phone', 'phone']);
});
