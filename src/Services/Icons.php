<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Services;

use ContentReactor\FabMenu\Events\RegisterIconsEvent;
use ContentReactor\FabMenu\Plugin;
use Craft;
use craft\helpers\{
	FileHelper,
	Inflector,
	StringHelper,
};
use yii\base\Component;

/**
 * Collects the icons buttons can wear. They are inline SVGs drawn with `currentColor`, so a page pays for the
 * icons it shows and nothing else.
 *
 * A project adds its own from a folder of SVG files, which the plugin's settings name. They are listed ahead of
 * the ones the plugin comes with, and take the place of those they share a handle with.
 *
 * Code can listen for {@see self::EVENT_REGISTER_ICONS} to add more, as markup or as the path of an SVG file:
 *
 * ```php
 * use ContentReactor\FabMenu\Events\RegisterIconsEvent;
 * use ContentReactor\FabMenu\Services\Icons;
 * use yii\base\Event;
 *
 * Event::on(Icons::class, Icons::EVENT_REGISTER_ICONS, function(RegisterIconsEvent $event): void {
 *     $event->icons['ticket'] = '@root/icons/ticket.svg';
 * });
 * ```
 */
class Icons extends Component
{
	public const EVENT_REGISTER_ICONS = 'registerIcons';

	/**
	 * @var array<string, string>|null Markup or file paths, by handle
	 */
	private ?array $icons = null;

	/**
	 * @var array<string, string|null> Markup read so far, by handle
	 */
	private array $svg = [];

	/**
	 * @return list<string> The handles of every registered icon
	 */
	public function getHandles(): array
	{
		return array_keys($this->all());
	}

	public function hasIcon(string $handle): bool
	{
		return isset($this->all()[$handle]);
	}

	/**
	 * @return string What the icon is called, for those who can't see it
	 */
	public function getLabel(string $handle): string
	{
		return Inflector::humanize(str_replace('-', '_', $handle), true);
	}

	/**
	 * @return string|null The icon's SVG markup, ready to print. `null` for icons that aren't registered or can't be read.
	 */
	public function getSvg(string $handle): ?string
	{
		if (array_key_exists($handle, $this->svg)) {
			return $this->svg[$handle];
		}

		$icon = $this->all()[$handle] ?? null;

		if ($icon === null) {
			return $this->svg[$handle] = null;
		}

		// Anything that doesn't look like markup is a path, possibly an aliased one
		if ($icon !== '' && !str_contains($icon, '<')) {
			$path = Craft::getAlias($icon, false);
			$icon = is_string($path) && is_file($path) ? (string)file_get_contents($path) : '';
		}

		return $this->svg[$handle] = $this->normalize($icon);
	}

	/**
	 * @return array<string, string>
	 */
	private function all(): array
	{
		if ($this->icons !== null) {
			return $this->icons;
		}

		$folder = Plugin::getInstance()->getSettings()->getIconsPath();

		// The project's own first: they are the ones it is most likely to pick
		$icons = $folder !== null ? $this->filesIn($folder) : [];
		$icons += $this->filesIn(dirname(__DIR__) . '/icons');

		$event = new RegisterIconsEvent(['icons' => $icons]);
		$this->trigger(self::EVENT_REGISTER_ICONS, $event);

		return $this->icons = $event->icons;
	}

	/**
	 * @return array<string, string> The SVG files of a folder by handle, which is their name in lowercase words
	 *   joined by hyphens, in alphabetical order
	 */
	private function filesIn(string $folder): array
	{
		$icons = [];

		foreach (FileHelper::findFiles($folder, ['only' => ['*.svg'], 'recursive' => false]) as $file) {
			$handle = StringHelper::toKebabCase(pathinfo($file, PATHINFO_FILENAME));

			if ($handle !== '') {
				$icons[$handle] = $file;
			}
		}

		ksort($icons);

		return $icons;
	}

	/**
	 * Makes an icon decorative, as the button around it carries the name, and drops what would fight the
	 * stylesheet over its size.
	 */
	private function normalize(string $svg): ?string
	{
		// Only the element itself: no XML declaration, doctype or comments ahead of it
		if (preg_match('/<svg\b[^>]*>.*<\/svg>/is', $svg, $match) !== 1) {
			return null;
		}

		return (string)preg_replace_callback('/^<svg\b([^>]*)>/i', static function(array $tag): string {
			$attributes = (string)preg_replace('/\s(?:width|height|aria-hidden|focusable|class)\s*=\s*("[^"]*"|\'[^\']*\')/i', '', $tag[1]);

			return '<svg' . rtrim($attributes) . ' aria-hidden="true" focusable="false">';
		}, trim($match[0]));
	}
}
