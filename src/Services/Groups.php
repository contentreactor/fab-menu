<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Services;

use ContentReactor\FabMenu\Elements\Group;
use ContentReactor\FabMenu\Events\GroupEvent;
use ContentReactor\FabMenu\migrations\Install;
use ContentReactor\FabMenu\Models\Button;
use ContentReactor\FabMenu\Plugin;
use ContentReactor\FabMenu\Records\{
	Button as ButtonRecord,
	Group as GroupRecord,
};
use Craft;
use craft\db\{
	Query,
	Table,
};
use craft\errors\ElementNotFoundException;
use craft\helpers\{
	Db,
	Json,
};
use Throwable;
use yii\base\Component;

/**
 * Loads, saves and deletes groups, along with their buttons.
 *
 * Groups are elements, so a group is loaded for a site: with its name, its status and what its buttons say there. The
 * order of the groups is the same on every site.
 *
 * The Lite edition works with one group: the first one in the list. It can't add a second, and where a site has
 * more of them from its time on Pro, they are kept as they are and left off the site until it's on Pro again.
 */
class Groups extends Component
{
	public const EVENT_BEFORE_SAVE_GROUP = 'beforeSaveGroup';

	public const EVENT_AFTER_SAVE_GROUP = 'afterSaveGroup';

	public const EVENT_BEFORE_DELETE_GROUP = 'beforeDeleteGroup';

	public const EVENT_AFTER_DELETE_GROUP = 'afterDeleteGroup';

	/**
	 * @var array<int, array<int, Group>> Every group by ID, in order, by the site they were loaded for
	 */
	private array $groups = [];

	/**
	 * @return Group[] Every group, in the order they're sorted in, once each: on the site, by default the current one,
	 *   where they're on it, and on the first site they're on where they're not
	 */
	public function getAllGroups(?int $siteId = null): array
	{
		return array_values($this->groups($siteId));
	}

	/**
	 * @return Group[] The groups that are on the site, by default the current one, and switched on for it
	 */
	public function getEnabledGroups(?int $siteId = null): array
	{
		$siteId ??= self::currentSiteId();

		return array_values(array_filter(
			$this->groups($siteId),
			static fn(Group $group): bool => $group->siteId === $siteId && $group->isLive(),
		));
	}

	/**
	 * @return Group[] The groups the plugin's edition works with: all of them on Pro, the first one on Lite
	 */
	public function getAvailableGroups(?int $siteId = null): array
	{
		$groups = $this->getAllGroups($siteId);

		return Plugin::getInstance()->isPro() ? $groups : array_slice($groups, 0, Plugin::LITE_GROUPS);
	}

	/**
	 * @return bool Whether the plugin's edition works with a group. Always, for one that isn't stored yet:
	 *   whether it can be stored is {@see self::canCreateGroup()}'s to say.
	 */
	public function isAvailable(Group $group): bool
	{
		if ($group->id === null || Plugin::getInstance()->isPro()) {
			return true;
		}

		foreach ($this->getAvailableGroups() as $available) {
			if ($available->id === $group->id) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @return bool Whether another group can be added. Always on Pro, and on Lite as long as there is none yet.
	 */
	public function canCreateGroup(): bool
	{
		return Plugin::getInstance()->isPro() || count($this->groups(null)) < Plugin::LITE_GROUPS;
	}

	/**
	 * @return Group|null The group, on the site where it's on it, and on the first site it's on otherwise
	 */
	public function getGroupById(int $id, ?int $siteId = null): ?Group
	{
		return $this->groups($siteId)[$id] ?? null;
	}

	/**
	 * @return Group|null The group, on the site where it's on it, and on the first site it's on otherwise
	 */
	public function getGroupByUid(string $uid, ?int $siteId = null): ?Group
	{
		foreach ($this->groups($siteId) as $group) {
			if ($group->uid === $uid) {
				return $group;
			}
		}

		return null;
	}

	/**
	 * Saves a group on its site, along with its buttons, and propagates it to the other sites it is on. Buttons the
	 * group no longer has are deleted, the rest keep their IDs.
	 *
	 * A new group refused by the plugin's edition gets an error under `edition`. A new group that isn't on the site
	 * it was made on is saved on the first site it's on.
	 */
	public function saveGroup(Group $group, bool $runValidation = true): bool
	{
		$isNew = $group->id === null;

		if ($isNew && !$this->canCreateGroup()) {
			$group->addError('edition', Plugin::liteMessage());

			return false;
		}

		$event = new GroupEvent(['group' => $group, 'isNew' => $isNew]);
		$this->trigger(self::EVENT_BEFORE_SAVE_GROUP, $event);

		if (!$event->isValid) {
			return false;
		}

		if ($runValidation && !$group->validate()) {
			Craft::info('Group not saved due to validation errors.', __METHOD__);

			return false;
		}

		$siteIds = $group->getSupportedSites();

		// What a new group says goes to its sites from the first of them. One that's saved as it is goes there too.
		// Not before it's valid: one that isn't stays on the site it's edited on, to be put right there.
		if (!in_array($group->siteId, $siteIds, true) && ($isNew || !$runValidation)) {
			$group->siteId = $siteIds[0];
		}

		try {
			$saved = Craft::$app->getElements()->saveElement($group, false);
		} catch (ElementNotFoundException) {
			$group->addError('id', Craft::t(Plugin::HANDLE, 'That group doesn’t exist any more.'));

			return false;
		} finally {
			$this->reset();
		}

		if (!$saved) {
			return false;
		}

		$this->trigger(self::EVENT_AFTER_SAVE_GROUP, new GroupEvent(['group' => $group, 'isNew' => $isNew]));

		return true;
	}

	public function deleteGroupById(int $id): bool
	{
		$group = $this->getGroupById($id);

		return $group !== null && $this->deleteGroup($group);
	}

	/**
	 * Deletes a group from every site, along with its buttons. For good: there is no trash to restore it from.
	 */
	public function deleteGroup(Group $group): bool
	{
		if ($group->id === null) {
			return false;
		}

		$event = new GroupEvent(['group' => $group]);
		$this->trigger(self::EVENT_BEFORE_DELETE_GROUP, $event);

		if (!$event->isValid) {
			return false;
		}

		// What the plugin's tables have of it goes with the element, by the foreign keys
		$deleted = Craft::$app->getElements()->deleteElement($group, true);

		$this->reset();

		if (!$deleted) {
			return false;
		}

		$this->trigger(self::EVENT_AFTER_DELETE_GROUP, new GroupEvent(['group' => $group]));

		return true;
	}

	/**
	 * Sorts the groups the way their IDs are listed.
	 *
	 * @param array<int|string> $ids
	 */
	public function reorderGroups(array $ids): bool
	{
		$transaction = Craft::$app->getDb()->beginTransaction();

		try {
			foreach (array_values($ids) as $index => $id) {
				Db::update(Install::GROUPS, ['sortOrder' => $index + 1], ['id' => (int)$id], [], false);
			}

			$transaction->commit();
		} catch (Throwable $e) {
			$transaction->rollBack();

			throw $e;
		}

		$this->reset();

		// The order is what pages show them in, and which one Lite shows
		Craft::$app->getElements()->invalidateCachesForElementType(Group::class);

		return true;
	}

	/**
	 * Brings the groups up to date with the sites, after one was added, changed or deleted: a group goes onto a site
	 * that joined a site group or took a language it's on, and off a site that left. A group whose sites are all gone
	 * goes with them.
	 *
	 * A group whose picks no site matches any more, while sites it was on are still there (one took another language,
	 * say), stays as it is: shown on none of them, with what it says there, until its picks are fixed.
	 */
	public function applySiteChanges(): void
	{
		// Craft keeps a deleted site's rows until garbage collection, so they don't count
		$orphans = (new Query())
			->select(['groups.id'])
			->from(['groups' => Install::GROUPS])
			->where(['not exists', (new Query())
				->from(['elements_sites' => Table::ELEMENTS_SITES])
				->where('[[elements_sites.elementId]] = [[groups.id]]')
				->andWhere(['elements_sites.siteId' => Craft::$app->getSites()->getAllSiteIds(true)])])
			->column();

		if ($orphans !== []) {
			Db::delete(Table::ELEMENTS, ['id' => $orphans]);
		}

		$this->reset();

		foreach ($this->getAllGroups() as $group) {
			$siteIds = $group->getSiteTargeting()->getSiteIds();

			if ($siteIds === []) {
				continue;
			}

			$current = array_map('intval', (new Query())
				->select(['siteId'])
				->from(Table::ELEMENTS_SITES)
				->where(['elementId' => $group->id])
				->column());

			sort($siteIds);
			sort($current);

			if ($siteIds === $current) {
				continue;
			}

			// Saved from a site it stays on, so what it says there isn't lost. One that's on none of its old sites
			// any more starts out on its new ones with what it said on the old.
			if (!in_array($group->siteId, $siteIds, true)) {
				$stays = array_values(array_intersect($current, $siteIds));
				$group = $stays !== []
					? Group::find()->id($group->id)->siteId($stays[0])->status(null)->one() ?? $group
					: $group;

				if (!in_array($group->siteId, $siteIds, true)) {
					$group->siteId = $siteIds[0];
				}
			}

			$group->resaving = true;
			Craft::$app->getElements()->saveElement($group, false);
		}

		$this->reset();
	}

	/**
	 * Forgets the groups loaded so far, e.g. after their tables were changed behind the service's back.
	 */
	public function reset(): void
	{
		$this->groups = [];
	}

	/**
	 * Gives groups their buttons, with what they say on each group's site.
	 *
	 * @param Group[] $groups
	 * @internal Called by the groups' element query
	 */
	public function populateButtons(array $groups): void
	{
		$groups = array_filter($groups, static fn(Group $group): bool => $group->id !== null);

		if ($groups === []) {
			return;
		}

		$rows = (new Query())
			->from(Install::BUTTONS)
			->where(['groupId' => array_map(static fn(Group $group): int => (int)$group->id, $groups)])
			->orderBy(['sortOrder' => SORT_ASC, 'id' => SORT_ASC])
			->all();

		$siteRows = [];

		if ($rows !== []) {
			$siteQuery = (new Query())
				->select(['buttonId', 'siteId', 'label', 'value', 'options'])
				->from(Install::BUTTONS_SITES)
				->where([
					'buttonId' => array_column($rows, 'id'),
					'siteId' => array_unique(array_map(static fn(Group $group): int => (int)$group->siteId, $groups)),
				]);

			foreach ($siteQuery->all() as $siteRow) {
				$siteRows[$siteRow['buttonId'] . '-' . $siteRow['siteId']] = $siteRow;
			}
		}

		foreach ($groups as $group) {
			$buttons = [];

			foreach ($rows as $row) {
				if ((int)$row['groupId'] !== $group->id) {
					continue;
				}

				$settings = self::decode($row['settings']);
				$site = $siteRows[$row['id'] . '-' . $group->siteId] ?? null;
				$options = self::decode($site['options'] ?? null);

				$buttons[] = new Button([
					'id' => (int)$row['id'],
					'uid' => $row['uid'],
					'sortOrder' => $row['sortOrder'] !== null ? (int)$row['sortOrder'] : null,
					'enabled' => (bool)$row['enabled'],
					'type' => (string)$row['type'],
					'icon' => (string)$row['icon'],
					'backgroundColor' => is_string($settings['backgroundColor'] ?? null) ? $settings['backgroundColor'] : '',
					'iconColor' => is_string($settings['iconColor'] ?? null) ? $settings['iconColor'] : '',
					'outlineColor' => is_string($settings['outlineColor'] ?? null) ? $settings['outlineColor'] : '',
					'labelMode' => is_string($settings['labelMode'] ?? null) ? $settings['labelMode'] : '',
					'siteId' => $site !== null ? (int)$site['siteId'] : null,
					'label' => (string)($site['label'] ?? ''),
					'value' => (string)($site['value'] ?? ''),
					'options' => $options,
				]);
			}

			$group->setButtons($buttons);
		}
	}

	/**
	 * Stores what every site shares of a group: its settings, and its buttons without what they say.
	 *
	 * @internal Called when the group is saved on its first site
	 */
	public function saveSharedData(Group $group, bool $isNew): void
	{
		$record = $isNew ? null : GroupRecord::findOne($group->id);

		if ($record === null) {
			$record = new GroupRecord();
			$record->id = (int)$group->id;
		}

		// The group label is what the group says on its site, and is stored with the site's texts
		$appearance = $group->getAppearance()->toStorage();
		unset($appearance['triggerLabel']);

		$record->appearance = Json::encode($appearance);
		$record->rules = Json::encode($group->getRules()->toStorage());
		$record->siteTargeting = Json::encode($group->getSiteTargeting()->toStorage());
		$record->textTranslationMethod = $group->textTranslationMethod;
		$record->valueTranslationMethod = $group->valueTranslationMethod;

		if ($record->getIsNewRecord() || $record->sortOrder === null) {
			// New groups go last
			$record->sortOrder = ((int)GroupRecord::find()->max('[[sortOrder]]')) + 1;
		}

		$record->save(false);
		$group->sortOrder = (int)$record->sortOrder;

		$this->saveButtons($group);

		// What the group said on the sites it has left
		$siteIds = $group->getSupportedSites();

		Db::delete(Install::GROUPS_SITES, [
			'and',
			['groupId' => $group->id],
			['not', ['siteId' => $siteIds]],
		]);
		Db::delete(Install::BUTTONS_SITES, [
			'and',
			['buttonId' => (new Query())->select(['id'])->from(Install::BUTTONS)->where(['groupId' => $group->id])],
			['not', ['siteId' => $siteIds]],
		]);
	}

	/**
	 * Stores what a group and its buttons say on the group's site.
	 *
	 * @internal Called when the group is saved on a site, the first one and the ones it's propagated to
	 */
	public function saveSiteData(Group $group): void
	{
		Db::upsert(Install::GROUPS_SITES, [
			'groupId' => $group->id,
			'siteId' => $group->siteId,
			'triggerLabel' => $group->getAppearance()->triggerLabel,
		]);

		foreach ($group->getButtons() as $button) {
			Db::upsert(Install::BUTTONS_SITES, [
				'buttonId' => $button->id,
				'siteId' => $group->siteId,
				'label' => $button->label,
				'value' => $button->value,
				'options' => Json::encode($button->options),
			]);

			$button->siteId = $group->siteId;
		}
	}

	/**
	 * @return array<int, Group>
	 */
	private function groups(?int $siteId): array
	{
		$siteId ??= self::currentSiteId();

		if (isset($this->groups[$siteId])) {
			return $this->groups[$siteId];
		}

		$groups = Group::find()
			->site('*')
			->preferSites([$siteId])
			->unique()
			->status(null)
			->all();

		$this->groups[$siteId] = [];

		foreach ($groups as $group) {
			$this->groups[$siteId][(int)$group->id] = $group;
		}

		return $this->groups[$siteId];
	}

	/**
	 * Stores the buttons without what they say: that's {@see self::saveSiteData()}'s. A button that does something else
	 * now starts over on the other sites with what it says on this one, as what they had was for the old action.
	 */
	private function saveButtons(Group $group): void
	{
		/** @var array<int, ButtonRecord> $existing */
		$existing = ButtonRecord::find()
			->where(['groupId' => $group->id])
			->indexBy('id')
			->all();

		$kept = [];

		foreach ($group->getButtons() as $index => $button) {
			// An ID that isn't one of the group's buttons is a button of another group, or one deleted since
			$record = $button->id !== null ? ($existing[$button->id] ?? null) : null;
			$record ??= new ButtonRecord();
			$retyped = !$record->getIsNewRecord() && $record->type !== $button->type;

			$record->groupId = (int)$group->id;
			$record->sortOrder = $index + 1;
			$record->enabled = $button->enabled;
			$record->type = $button->type;
			$record->icon = $button->icon;
			$record->settings = Json::encode($button->getSettings());
			$record->save(false);

			$button->id = $record->id;
			$button->uid = $record->uid;
			$button->groupId = $record->groupId;
			$button->sortOrder = $record->sortOrder;

			if ($retyped) {
				Db::delete(Install::BUTTONS_SITES, [
					'and',
					['buttonId' => $record->id],
					['not', ['siteId' => $group->siteId]],
				]);
			}

			$kept[] = $record->id;
		}

		foreach (array_diff(array_keys($existing), $kept) as $id) {
			$existing[$id]->delete();
		}
	}

	private static function currentSiteId(): int
	{
		return (int)Craft::$app->getSites()->getCurrentSite()->id;
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function decode(mixed $json): array
	{
		$decoded = is_string($json) && $json !== '' ? Json::decodeIfJson($json) : [];

		return is_array($decoded) ? $decoded : [];
	}
}
