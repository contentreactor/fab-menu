<?php
declare(strict_types=1);

// Gives the sandbox a few groups to look at, unless it has some already. Run by `ddev setup`.

use ContentReactor\FabMenu\Elements\Group;
use ContentReactor\FabMenu\Plugin;

define('CRAFT_BASE_PATH', __DIR__);
define('CRAFT_VENDOR_PATH', dirname(__DIR__, 2) . '/vendor');

require CRAFT_VENDOR_PATH . '/autoload.php';

/** @var craft\console\Application $app */
$app = require CRAFT_VENDOR_PATH . '/craftcms/cms/bootstrap/console.php';

$plugin = Plugin::getInstance();

// The sandbox runs on Pro, so everything the plugin does is there to try. Nothing here ends a request, which is
// when Craft would write the project config, so that is asked for.
if (!$plugin->isPro()) {
	Craft::$app->getPlugins()->switchEdition(Plugin::HANDLE, Plugin::EDITION_PRO);
	Craft::$app->getProjectConfig()->saveModifiedConfigData();
	Craft::$app->getProjectConfig()->writeYamlFiles();

	echo "Switched the sandbox to FAB Menu Pro.\n";
}

$groups = $plugin->getGroups();

if ($groups->getAllGroups() !== []) {
	echo "The sandbox has groups already, so none were added.\n";
	exit(0);
}

$demos = [
	[
		'title' => 'Contact menu',
		// A heartbeat every four seconds, until the visitor has opened the menu
		'appearance' => [
			'triggerLabel' => 'Contact us',
			'animation' => 'heartbeat',
			'animationPause' => 3,
			'animationStopOnUse' => true,
		],
		'buttons' => [
			['type' => 'phone', 'value' => '+43 1 234 56 78', 'label' => 'Call us'],
			['type' => 'email', 'value' => 'hello@example.com', 'label' => 'Write to us', 'options' => ['subject' => 'Hello']],
			['type' => 'whatsapp', 'value' => '+43 660 1234567', 'label' => 'WhatsApp', 'backgroundColor' => '#128c7e'],
			['type' => 'url', 'value' => 'contact', 'label' => 'Contact page', 'icon' => 'map-pin'],
		],
	],
	[
		'title' => 'Page tools',
		'appearance' => [
			'position' => 'bottom-left',
			'layout' => 'stack',
			'size' => 'small',
			'shape' => 'rounded',
			'backgroundColor' => '#111827',
			// Halfway up the left side on mobile, out of the way of the bar along the bottom
			'mobileFollowsDesktop' => false,
			'mobilePosition' => 'left',
			'mobileDirection' => 'vertical',
			'mobileOffsetX' => 8,
		],
		'rules' => ['scrollPercent' => 20],
		'buttons' => [
			['type' => 'backToTop'],
			['type' => 'share'],
		],
	],
	[
		'title' => 'Campaign bar',
		'appearance' => [
			'position' => 'bottom',
			'direction' => 'horizontal',
			'layout' => 'stack',
			'shape' => 'square',
			'backgroundColor' => '#b45309',
			// Its buttons bounce one after another, twice, whenever the visitor has done nothing for five seconds
			'animation' => 'bounce',
			'animationTarget' => 'sequence',
			'animationRuns' => 2,
			'animationStart' => 'idle',
			'animationWait' => 5,
		],
		'buttons' => [
			['type' => 'url', 'value' => 'blog/post', 'label' => 'Read the story', 'icon' => 'file'],
			['type' => 'copy', 'value' => 'SUMMER24', 'label' => 'Copy the code', 'icon' => 'gift'],
		],
	],
];

foreach ($demos as $demo) {
	$group = new Group([
		'title' => $demo['title'],
		'siteId' => Craft::$app->getSites()->getPrimarySite()->id,
	]);
	$group->getAppearance()->setAttributes($demo['appearance'] ?? []);
	$group->getRules()->setAttributes($demo['rules'] ?? []);
	$group->setButtons($demo['buttons']);

	if (!$groups->saveGroup($group)) {
		fwrite(STDERR, "Couldn't save “{$demo['title']}”: " . json_encode($group->getErrors()) . "\n");
		exit(1);
	}

	echo "Added “{$demo['title']}”.\n";
}
