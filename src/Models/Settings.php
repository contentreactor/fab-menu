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

	/**
	 * Whether each group gets a link at the start of the page that takes keyboard users straight to it. The groups
	 * come last on the page, so without one the Tab key reaches them after everything else.
	 */
	public bool $skipLink = true;

	/**
	 * What the skip link says, with `{label}` for the group's name. Blank for the plugin's own wording, in the
	 * site's language. Anything else goes through the site's translations.
	 */
	public string $skipLinkLabel = '';

	/**
	 * A CSS selector for the site's own list of skip links, which the plugin's go at the end of. Blank to go right
	 * after the site's first skip link, or at the very start of the page where it has none.
	 */
	public string $skipLinkContainer = '';

	/**
	 * Whether the page keeps room at the bottom of the screen for the groups there, so that what the Tab key moves
	 * to doesn't end up behind their buttons. A page that can't scroll far enough for that gets the room at its end,
	 * once the focus needs it.
	 */
	public bool $keepFocusVisible = true;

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
			[['dataLayerEvent', 'iconsPath', 'skipLinkLabel', 'skipLinkContainer'], 'trim'],
			[['autoInject', 'includeCss', 'skipLink', 'keepFocusVisible', 'trackClicks'], 'boolean'],
			[['mobileBreakpoint'], 'integer', 'min' => 320, 'max' => 2_560],
			[['skipLinkLabel', 'skipLinkContainer'], 'string', 'max' => 255],
			[['dataLayerEvent'], 'required'],
			[['dataLayerEvent'], 'match', 'pattern' => '/^[A-Za-z][A-Za-z0-9_.\-]*$/'],
			[['dataLayerEvent'], 'string', 'max' => 100],
			[['iconsPath'], 'string', 'max' => 255],
			[['iconsPath'], 'validateIconsPath'],
		];
	}

	/**
	 * @param string $label The name of the group the link leads to
	 * @return string What a group's skip link says
	 */
	public function getSkipLinkText(string $label): string
	{
		$text = trim($this->skipLinkLabel);

		return $text !== ''
			? Craft::t('site', $text, ['label' => $label])
			: Craft::t(Plugin::HANDLE, 'Skip to: {label}', ['label' => $label]);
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
			'skipLink' => Craft::t(Plugin::HANDLE, 'Add a skip link'),
			'skipLinkLabel' => Craft::t(Plugin::HANDLE, 'Skip link text'),
			'skipLinkContainer' => Craft::t(Plugin::HANDLE, 'Skip link container'),
			'keepFocusVisible' => Craft::t(Plugin::HANDLE, 'Keep focused elements clear of the buttons'),
			'trackClicks' => Craft::t(Plugin::HANDLE, 'Push clicks to the data layer'),
			'dataLayerEvent' => Craft::t(Plugin::HANDLE, 'Data layer event'),
			'iconsPath' => Craft::t(Plugin::HANDLE, 'Icon folder'),
		];
	}
}
