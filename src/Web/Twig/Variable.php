<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Web\Twig;

use ContentReactor\FabMenu\Models\Group;
use ContentReactor\FabMenu\Plugin;
use craft\helpers\Template;
use Twig\Markup;

/**
 * What templates reach as `craft.fabMenu`.
 */
class Variable
{
	/**
	 * Prints the groups shown on the current page, for templates that place them themselves:
	 *
	 * ```twig
	 * {{ craft.fabMenu.render() }}
	 * ```
	 *
	 * A page that prints them this way doesn't get them added before `</body>` a second time.
	 */
	public function render(): Markup
	{
		return Template::raw(Plugin::getInstance()->getFrontend()->render());
	}

	/**
	 * Prints one group, whatever its rules say, by its ID or UID. Nothing for a group the plugin's edition leaves
	 * off the site.
	 */
	public function renderGroup(Group|int|string $group): Markup
	{
		$groups = Plugin::getInstance()->getGroups();

		if (is_int($group) || (is_string($group) && ctype_digit($group))) {
			$group = $groups->getGroupById((int)$group);
		} elseif (is_string($group)) {
			$group = $groups->getGroupByUid($group);
		}

		if (!$group instanceof Group || !$groups->isAvailable($group)) {
			return Template::raw('');
		}

		$frontend = Plugin::getInstance()->getFrontend();
		$html = $frontend->renderGroup($group);

		if ($html !== '') {
			$frontend->registerAssets();
		}

		return Template::raw($html);
	}

	/**
	 * @return bool Whether the plugin runs on its Pro edition, which has more than one group
	 */
	public function getIsPro(): bool
	{
		return Plugin::getInstance()->isPro();
	}

	/**
	 * @return Group[] Every group, in order
	 */
	public function getGroups(): array
	{
		return Plugin::getInstance()->getGroups()->getAllGroups();
	}

	/**
	 * @return Group[] The groups shown on the current page
	 */
	public function getVisibleGroups(): array
	{
		return Plugin::getInstance()->getVisibility()->getVisibleGroups();
	}
}
