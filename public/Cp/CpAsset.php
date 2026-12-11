<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Web\Assets\Cp;

use ContentReactor\FabMenu\Plugin;
use ContentReactor\FabMenu\Web\Assets\Front\FrontAsset;
use craft\web\{
	AssetBundle,
	View,
};
use craft\web\assets\cp\CpAsset as CraftCpAsset;

/**
 * The group edit screen: the button editor and the live preview.
 */
class CpAsset extends AssetBundle
{
	public $sourcePath = __DIR__ . '/dist';
	public $depends = [
		CraftCpAsset::class,
		// The preview shows the buttons the way the front end does
		FrontAsset::class,
	];
	public $js = [
		'js/app.js',
	];
	public $css = [
		'css/app.css',
	];

	/**
	 * @param View $view
	 */
	public function registerAssetFiles($view): void
	{
		parent::registerAssetFiles($view);

		// What the script says for itself, in the language of whoever is signed in
		$view->registerTranslations(Plugin::HANDLE, [
			'Couldn’t load the button’s fields.',
			'Nothing to show yet. Add a button, and give it something to do.',
		]);
	}
}
