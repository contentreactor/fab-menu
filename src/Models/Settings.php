<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Models;

use ContentReactor\FabMenu\Plugin;
use Craft;
use craft\base\Model;
use craft\helpers\App;

/**
 * The plugin's project config settings, overridable from `config/fab-menu.php`.
 */
class Settings extends Model
{
	/** Whether the groups are added to every page before `</body>`. Off for templates that print them themselves. */
	public bool $autoInject = true;

	/** Whether the plugin's stylesheet is loaded. Off for sites that style the buttons themselves. */
	public bool $includeCss = true;

	/** The viewport width, in pixels, from which a screen counts as desktop */
	public int $mobileBreakpoint = 768;

	/** Whether clicks are pushed to `window.dataLayer`, for Google Tag Manager and the like */
	public bool $trackClicks = false;

	/** The name of the event pushed to the data layer */
	public string $dataLayerEvent = 'fab_click';

	/**
	 * A folder of SVG files that join the icons buttons can wear, each under the name of its file. Takes an alias
	 * or an environment variable, e.g. `@root/icons`.
	 */
	public string $iconsPath = '';

	/**
	 * @return string|null The folder the setting names, with its alias or environment variable resolved.
	 *   `null` when there is none, or nothing where it points.
	 */
	public function getIconsPath(): ?string
	{
		$path = App::parseEnv(trim($this->iconsPath));

		return is_string($path) && $path !== '' && is_dir($path) ? $path : null;
	}

	/**
	 * @return array<mixed>
	 */
	protected function defineRules(): array
	{
		return [
			[['dataLayerEvent', 'iconsPath'], 'trim'],
			[['autoInject', 'includeCss', 'trackClicks'], 'boolean'],
			[['mobileBreakpoint'], 'integer', 'min' => 320, 'max' => 2_560],
			[['dataLayerEvent'], 'required'],
			[['dataLayerEvent'], 'match', 'pattern' => '/^[A-Za-z][A-Za-z0-9_.\-]*$/'],
			[['dataLayerEvent'], 'string', 'max' => 100],
			[['iconsPath'], 'string', 'max' => 255],
			[['iconsPath'], 'validateIconsPath'],
		];
	}

	public function validateIconsPath(string $attribute): void
	{
		if ($this->iconsPath !== '' && $this->getIconsPath() === null) {
			$this->addError($attribute, Craft::t(Plugin::HANDLE, 'There is no folder at that path.'));
		}
	}

	/**
	 * @return array<string, string>
	 */
	public function attributeLabels(): array
	{
		return [
			'autoInject' => Craft::t(Plugin::HANDLE, 'Add the buttons to every page'),
			'includeCss' => Craft::t(Plugin::HANDLE, 'Load the stylesheet'),
			'mobileBreakpoint' => Craft::t(Plugin::HANDLE, 'Desktop starts at'),
			'trackClicks' => Craft::t(Plugin::HANDLE, 'Push clicks to the data layer'),
			'dataLayerEvent' => Craft::t(Plugin::HANDLE, 'Data layer event'),
			'iconsPath' => Craft::t(Plugin::HANDLE, 'Icon folder'),
		];
	}
}
