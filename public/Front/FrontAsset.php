<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Web\Assets\Front;

use craft\web\AssetBundle;

/**
 * What the buttons need on the front end: one stylesheet and one script, without dependencies.
 */
class FrontAsset extends AssetBundle
{
	/**
	 * @var string The rules for groups with a place of their own on mobile. Not a file of the bundle: a page that
	 *   has such a group gets them inline, with the breakpoint from the settings written in.
	 */
	public const MOBILE_CSS = __DIR__ . '/dist/css/mobile.css';

	public $sourcePath = __DIR__ . '/dist';
	public $depends = [];
	public $js = [
		'js/app.js',
	];
	public $css = [
		'css/app.css',
	];
	public $jsOptions = [
		'defer' => true,
	];
}
