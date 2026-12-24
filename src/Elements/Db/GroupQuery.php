<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Elements\Db;

use ContentReactor\FabMenu\Elements\Group;
use ContentReactor\FabMenu\migrations\Install;
use ContentReactor\FabMenu\Plugin;
use craft\base\ElementInterface;
use craft\elements\db\ElementQuery;
use craft\helpers\ArrayHelper;

/**
 * Finds groups, in the order they are sorted in, along with their buttons and what all of it says on their site.
 *
 * @template TKey of array-key
 * @template TElement of Group
 * @extends ElementQuery<TKey, TElement>
 */
class GroupQuery extends ElementQuery
{
	/**
	 * @var array<string, int>
	 */
	protected array $defaultOrderBy = [
		'fabmenu_groups.sortOrder' => SORT_ASC,
		'elements.id' => SORT_ASC,
	];

	protected function beforePrepare(): bool
	{
		if (!parent::beforePrepare()) {
			return false;
		}

		$this->joinElementTable(Install::GROUPS);

		$this->query
			->addSelect([
				'fabmenu_groups.sortOrder',
				'fabmenu_groups.appearance',
				'fabmenu_groups.rules',
				'fabmenu_groups.siteTargeting',
				'fabmenu_groups.textTranslationMethod',
				'fabmenu_groups.valueTranslationMethod',
				'fabmenu_groups_sites.triggerLabel',
			])
			// What the group says on the site it's loaded for
			->leftJoin(
				['fabmenu_groups_sites' => Install::GROUPS_SITES],
				'[[fabmenu_groups_sites.groupId]] = [[elements.id]] AND [[fabmenu_groups_sites.siteId]] = [[elements_sites.siteId]]',
			);

		return true;
	}

	/**
	 * The group label is one of the appearance settings, and what the group says on its site: it goes in with them.
	 *
	 * @param array<string, mixed> $row
	 */
	public function createElement(array $row): ElementInterface
	{
		$triggerLabel = ArrayHelper::remove($row, 'triggerLabel');

		/** @var Group $group */
		$group = parent::createElement($row);
		$group->getAppearance()->triggerLabel = (string)$triggerLabel;

		return $group;
	}

	/**
	 * @param ElementInterface[] $elements
	 * @return ElementInterface[]
	 */
	public function afterPopulate(array $elements): array
	{
		$elements = parent::afterPopulate($elements);

		if (!$this->asArray) {
			/** @var Group[] $elements */
			Plugin::getInstance()->getGroups()->populateButtons($elements);
		}

		return $elements;
	}
}
