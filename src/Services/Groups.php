<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Services;

use ContentReactor\FabMenu\Events\GroupEvent;
use ContentReactor\FabMenu\Models\{
	Button,
	Group,
};
use ContentReactor\FabMenu\Plugin;
use ContentReactor\FabMenu\Records\{
	Button as ButtonRecord,
	Group as GroupRecord,
};
use Craft;
use craft\helpers\{
	Db,
	Json,
};
use Throwable;
use yii\base\Component;

/**
 * Loads, saves and deletes groups, along with their buttons.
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
	 * @var array<int, Group>|null Every group by ID, in order
	 */
	private ?array $groups = null;

	/**
	 * @return Group[] Every group, in the order they're sorted in
	 */
	public function getAllGroups(): array
	{
		return array_values($this->groups());
	}

	/**
	 * @return Group[] The groups that are switched on
	 */
	public function getEnabledGroups(): array
	{
		return array_values(array_filter($this->groups(), static fn(Group $group): bool => $group->enabled));
	}

	/**
	 * @return Group[] The groups the plugin's edition works with: all of them on Pro, the first one on Lite
	 */
	public function getAvailableGroups(): array
	{
		$groups = $this->getAllGroups();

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
		return Plugin::getInstance()->isPro() || count($this->groups()) < Plugin::LITE_GROUPS;
	}

	public function getGroupById(int $id): ?Group
	{
		return $this->groups()[$id] ?? null;
	}

	public function getGroupByUid(string $uid): ?Group
	{
		foreach ($this->groups() as $group) {
			if ($group->uid === $uid) {
				return $group;
			}
		}

		return null;
	}

	/**
	 * Saves a group and its buttons. Buttons the group no longer has are deleted, the rest keep their IDs.
	 * A new group is refused where the plugin's edition has no room for another, with an error under `edition`.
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

		$record = $isNew ? new GroupRecord() : GroupRecord::findOne($group->id);

		if ($record === null) {
			$group->addError('id', Craft::t(Plugin::HANDLE, 'That group doesn’t exist any more.'));

			return false;
		}

		$transaction = Craft::$app->getDb()->beginTransaction();

		try {
			$record->name = $group->name;
			$record->enabled = $group->enabled;
			$record->siteId = $group->siteId;
			$record->appearance = Json::encode($group->getAppearance()->toStorage());
			$record->rules = Json::encode($group->getRules()->toStorage());

			if ($isNew) {
				// New groups go last
				$record->sortOrder = ((int)GroupRecord::find()->max('[[sortOrder]]')) + 1;
			}

			$record->save(false);

			$group->id = $record->id;
			$group->uid = $record->uid;
			$group->sortOrder = $record->sortOrder;

			$this->saveButtons($group);

			$transaction->commit();
		} catch (Throwable $e) {
			$transaction->rollBack();

			throw $e;
		}

		$this->groups = null;

		$this->trigger(self::EVENT_AFTER_SAVE_GROUP, new GroupEvent(['group' => $group, 'isNew' => $isNew]));

		return true;
	}

	public function deleteGroupById(int $id): bool
	{
		$group = $this->getGroupById($id);

		return $group !== null && $this->deleteGroup($group);
	}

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

		// The buttons go with the group, by the foreign key
		Db::delete(GroupRecord::tableName(), ['id' => $group->id]);

		$this->groups = null;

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
				Db::update(GroupRecord::tableName(), ['sortOrder' => $index + 1], ['id' => (int)$id], [], false);
			}

			$transaction->commit();
		} catch (Throwable $e) {
			$transaction->rollBack();

			throw $e;
		}

		$this->groups = null;

		return true;
	}

	/**
	 * Forgets the groups loaded so far, e.g. after their tables were changed behind the service's back.
	 */
	public function reset(): void
	{
		$this->groups = null;
	}

	/**
	 * @return array<int, Group>
	 */
	private function groups(): array
	{
		if ($this->groups !== null) {
			return $this->groups;
		}

		/** @var GroupRecord[] $records */
		$records = GroupRecord::find()
			->with('buttons')
			->orderBy(['sortOrder' => SORT_ASC, 'id' => SORT_ASC])
			->all();

		$this->groups = [];

		foreach ($records as $record) {
			$this->groups[$record->id] = $this->createGroup($record);
		}

		return $this->groups;
	}

	private function createGroup(GroupRecord $record): Group
	{
		$group = new Group([
			'id' => $record->id,
			'uid' => $record->uid,
			'name' => $record->name,
			'enabled' => (bool)$record->enabled,
			'siteId' => $record->siteId,
			'sortOrder' => $record->sortOrder,
			'dateCreated' => $record->dateCreated,
			'dateUpdated' => $record->dateUpdated,
		]);

		$group->setAppearance(self::decode($record->appearance));
		$group->setRules(self::decode($record->rules));
		$group->setButtons(array_map(static function(ButtonRecord $button): Button {
			$settings = self::decode($button->settings);

			return new Button([
				'id' => $button->id,
				'uid' => $button->uid,
				'groupId' => $button->groupId,
				'sortOrder' => $button->sortOrder,
				'enabled' => (bool)$button->enabled,
				'type' => $button->type,
				'value' => (string)$button->value,
				'label' => (string)$button->label,
				'icon' => (string)$button->icon,
				'backgroundColor' => is_string($settings['backgroundColor'] ?? null) ? $settings['backgroundColor'] : '',
				'iconColor' => is_string($settings['iconColor'] ?? null) ? $settings['iconColor'] : '',
				'options' => is_array($settings['options'] ?? null) ? $settings['options'] : [],
			]);
		}, $record->buttons));

		return $group;
	}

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

			$record->groupId = (int)$group->id;
			$record->sortOrder = $index + 1;
			$record->enabled = $button->enabled;
			$record->type = $button->type;
			$record->value = $button->value;
			$record->label = $button->label;
			$record->icon = $button->icon;
			$record->settings = Json::encode($button->getSettings());
			$record->save(false);

			$button->id = $record->id;
			$button->uid = $record->uid;
			$button->groupId = $record->groupId;
			$button->sortOrder = $record->sortOrder;

			$kept[] = $record->id;
		}

		foreach (array_diff(array_keys($existing), $kept) as $id) {
			$existing[$id]->delete();
		}
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function decode(?string $json): array
	{
		$decoded = $json !== null && $json !== '' ? Json::decodeIfJson($json) : [];

		return is_array($decoded) ? $decoded : [];
	}
}
