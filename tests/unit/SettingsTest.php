<?php
declare(strict_types=1);

use ContentReactor\FabMenu\Models\Settings;
use ContentReactor\FabMenu\Plugin;

test('adds the buttons to every page with the plugin’s stylesheet by default', function () {
	$settings = new Settings();

	expect($settings->autoInject)->toBeTrue()
		->and($settings->includeCss)->toBeTrue()
		->and($settings->mobileBreakpoint)->toBe(768)
		->and($settings->skipLink)->toBeTrue()
		->and($settings->skipLinkLabel)->toBe('')
		->and($settings->skipLinkContainer)->toBe('')
		->and($settings->keepFocusVisible)->toBeTrue()
		->and($settings->trackClicks)->toBeFalse()
		->and($settings->dataLayerEvent)->toBe('fab_click')
		->and($settings->iconsPath)->toBe('')
		->and($settings->validate())->toBeTrue();
});

test('says what a skip link says, in its own words or the site’s', function () {
	$settings = new Settings();

	expect($settings->getSkipLinkText('Contact us'))->toBe('Skip to: Contact us');

	$settings->skipLinkLabel = ' Straight to {label} ';

	expect($settings->getSkipLinkText('Contact us'))->toBe('Straight to Contact us');
});

test('takes the skip link settings the settings screen posts', function () {
	$settings = new Settings();
	$settings->setAttributes([
		'skipLink' => '',
		'skipLinkLabel' => ' Go to {label} ',
		'skipLinkContainer' => ' .skip-links ul ',
		'keepFocusVisible' => '',
	], false);

	expect($settings->validate())->toBeTrue()
		->and($settings->skipLink)->toBeFalse()
		->and($settings->skipLinkLabel)->toBe('Go to {label}')
		->and($settings->skipLinkContainer)->toBe('.skip-links ul')
		->and($settings->keepFocusVisible)->toBeFalse();
});

test('takes what the settings screen posts', function () {
	$settings = new Settings();
	$settings->setAttributes([
		'autoInject' => '',
		'includeCss' => '1',
		'mobileBreakpoint' => '1024',
		'trackClicks' => '1',
		'dataLayerEvent' => ' cta_click ',
	], false);

	expect($settings->validate())->toBeTrue()
		->and($settings->autoInject)->toBeFalse()
		->and($settings->mobileBreakpoint)->toBe(1_024)
		->and($settings->trackClicks)->toBeTrue()
		->and($settings->dataLayerEvent)->toBe('cta_click');
});

test('refuses breakpoints no screen has', function (mixed $breakpoint) {
	$settings = new Settings();
	$settings->setAttributes(['mobileBreakpoint' => $breakpoint], false);

	expect($settings->validate())->toBeFalse()
		->and($settings->hasErrors('mobileBreakpoint'))->toBeTrue();
})->with(['', '0', '100', '9000']);

test('refuses event names a data layer couldn’t be searched for', function (string $name) {
	$settings = new Settings(['dataLayerEvent' => $name]);

	expect($settings->validate())->toBeFalse()
		->and($settings->hasErrors('dataLayerEvent'))->toBeTrue();
})->with(['', 'two words', '1st', '<script>']);

test('takes an icon folder by its path, its alias or an environment variable', function () {
	$folder = Craft::$app->getPath()->getTempPath() . '/crfab-settings-icons';
	@mkdir($folder);
	Craft::setAlias('@crfabIcons', $folder);
	putenv("CRFAB_ICONS=$folder");
	$_SERVER['CRFAB_ICONS'] = $folder;

	try {
		foreach ([$folder, '@crfabIcons', '$CRFAB_ICONS', " $folder "] as $path) {
			$settings = new Settings(['iconsPath' => $path]);

			expect($settings->validate())->toBeTrue()
				->and($settings->getIconsPath())->toBe($folder);
		}
	} finally {
		putenv('CRFAB_ICONS');
		unset($_SERVER['CRFAB_ICONS']);
		rmdir($folder);
	}
});

test('refuses an icon folder that isn’t there', function (string $path) {
	$settings = new Settings(['iconsPath' => $path]);

	expect($settings->validate())->toBeFalse()
		->and($settings->getErrors('iconsPath'))->toBe(['There is no folder at that path.'])
		// Which the icons can live with, on a server the folder hasn't reached yet
		->and($settings->getIconsPath())->toBeNull();
})->with(['/nowhere/at/all', '@crfabNoSuchAlias/icons', '$CRFAB_NO_SUCH_VARIABLE']);

test('is saved to the project config', function () {
	$saved = Craft::$app->getPlugins()->savePluginSettings(plugin(), ['mobileBreakpoint' => 900, 'trackClicks' => true]);

	expect($saved)->toBeTrue()
		->and(plugin()->getSettings()->mobileBreakpoint)->toBe(900)
		->and(Craft::$app->getProjectConfig()->get('plugins.fab-menu.settings.mobileBreakpoint'))->toBe(900);
});

test('shows its settings screen', function () {
	getCp($this, 'settings/plugins/fab-menu')
		->assertOk()
		->assertSee('name="settings[autoInject]"')
		->assertSee('name="settings[mobileBreakpoint]"')
		->assertSee('name="settings[skipLink]"')
		->assertSee('name="settings[skipLinkLabel]"')
		->assertSee('name="settings[skipLinkContainer]"')
		->assertSee('name="settings[keepFocusVisible]"')
		->assertSee('name="settings[dataLayerEvent]"')
		->assertSee('id="settings-iconsPath-field"')
		// Icons come from that folder, and from nowhere else on this screen
		->assertDontSee('settings[icons]');
});

test('hides what the skip link says and where it goes while there is none', function () {
	expect(getCp($this, 'settings/plugins/fab-menu')->assertOk()->content)->toContain('<div id="settings-skip-link">');

	plugin()->getSettings()->skipLink = false;

	expect(getCp($this, 'settings/plugins/fab-menu')->assertOk()->content)->toContain('<div id="settings-skip-link" class="hidden">');
});

test('has the switch for click tracking on Pro, and a word about it on Lite', function () {
	$tip = 'Pushing clicks to the data layer comes with FAB Menu Pro.';
	plugin()->getSettings()->trackClicks = true;

	$html = getCp($this, 'settings/plugins/fab-menu')->assertOk()->assertDontSee($tip)->content;

	expect($html)->toMatch('/<button[^>]*id="settings-trackClicks"[^>]*aria-checked="true"/')
		->not->toMatch('/<button[^>]*id="settings-trackClicks"[^>]*\sdisabled/')
		->toMatch('/<div id="settings-tracking">/');

	useEdition(Plugin::EDITION_LITE);

	$html = getCp($this, 'settings/plugins/fab-menu')->assertOk()->assertSee($tip)->content;

	// Off and out of reach, as nothing is pushed
	expect($html)->toMatch('/<button[^>]*id="settings-trackClicks"[^>]*aria-checked="false"/')
		->toMatch('/<button[^>]*id="settings-trackClicks"[^>]*\sdisabled/')
		->toContain('<div id="settings-tracking" class="hidden">')
		// The switch posts nothing, so what is stored goes back with the form, for the day the site is on Pro
		->toContain('<input type="hidden" name="settings[trackClicks]" value="" disabled>')
		->toContain('<input type="hidden" name="settings[trackClicks]" value="1">')
		->toContain('name="settings[dataLayerEvent]"');
});
