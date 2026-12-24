<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\migrations;

use ContentReactor\FabMenu\Elements\Group;
use ContentReactor\FabMenu\Plugin;
use Craft;
use craft\base\Field;
use craft\db\{
	Migration,
	Query,
	Table,
};
use craft\helpers\{
	Json,
	StringHelper,
};

/**
 * Makes groups elements: what a group and its buttons say moves to tables of its own, for each site, and the group's
 * site becomes the sites it's on.
 *
 * - A group keeps its UID, which is what its HTML IDs are made of. It gets a new ID: the one of its element.
 * - A group that was on every site is on all sites, and one that was on one site is on that site.
 * - What a group said is what it says on each of its sites. Its texts are translated per language from now on, and
 *   its values are the same on every site, which is how it behaved until now.
 * - Buttons keep their IDs and UIDs.
 *
 * It's for the update from 1.1, or 1.0, which has the same tables, and only for that: an install of 1.2 or later makes
 * the tables as they are now, and Craft counts this migration as done there without running it.
 */
class m261218_100000_groups_as_elements extends Migration
{
	/** The schema version groups became elements in */
	private const SCHEMA_VERSION = '1.2.0';

	private const GROUPS = '{{%fabmenu_groups}}';

	private const GROUPS_SITES = '{{%fabmenu_groups_sites}}';

	private const BUTTONS = '{{%fabmenu_buttons}}';

	private const BUTTONS_SITES = '{{%fabmenu_buttons_sites}}';

	/** The groups as they were, put aside until every one of them has moved */
	private const GROUPS_BEFORE = '{{%fabmenu_groups_1_1}}';

	private const BUTTONS_BEFORE = '{{%fabmenu_buttons_1_1}}';

	public function safeUp(): bool
	{
		if (!self::isUpdateFromBefore()) {
			return true;
		}

		// The old tables are put aside rather than dropped, as MySQL commits each change to a table on the spot: a run
		// that stops partway can't be rolled back, and the next one starts over from what was put aside
		if (!$this->db->tableExists(self::GROUPS_BEFORE)) {
			// Elements already, whatever Craft has on record: there's nothing to move, and nothing to lose
			if ($this->db->columnExists(self::GROUPS, 'siteTargeting')) {
				return true;
			}

			$this->renameTable(self::GROUPS, self::GROUPS_BEFORE);
		}

		if (!$this->db->tableExists(self::BUTTONS_BEFORE)) {
			$this->renameTable(self::BUTTONS, self::BUTTONS_BEFORE);
		}

		// What a run that stopped partway made
		$this->dropTableIfExists(self::BUTTONS_SITES);
		$this->dropTableIfExists(self::BUTTONS);
		$this->dropTableIfExists(self::GROUPS_SITES);
		$this->dropTableIfExists(self::GROUPS);
		$this->delete(Table::ELEMENTS, ['type' => Group::class]);

		$groups = (new Query())->from(self::GROUPS_BEFORE)->orderBy(['sortOrder' => SORT_ASC, 'id' => SORT_ASC])->all();
		$buttons = (new Query())->from(self::BUTTONS_BEFORE)->orderBy(['sortOrder' => SORT_ASC, 'id' => SORT_ASC])->all();
		$siteIds = array_map('intval', (new Query())
			->select(['id'])
			->from(Table::SITES)
			->where(['dateDeleted' => null])
			->orderBy(['sortOrder' => SORT_ASC, 'id' => SORT_ASC])
			->column());
		$siteUids = (new Query())->select(['uid', 'id'])->from(Table::SITES)->indexBy('id')->column();

		$this->createTables();

		$sortOrder = 0;

		foreach ($groups as $group) {
			$oldSiteId = $group['siteId'] !== null ? (int)$group['siteId'] : null;
			$groupSiteIds = $oldSiteId === null ? $siteIds : array_values(array_intersect($siteIds, [$oldSiteId]));

			// A group on a site that's gone would have gone with it
			if ($groupSiteIds === []) {
				continue;
			}

			$this->insert(Table::ELEMENTS, [
				'type' => Group::class,
				'enabled' => (bool)$group['enabled'],
				'archived' => false,
				'dateCreated' => $group['dateCreated'],
				'dateUpdated' => $group['dateUpdated'],
				'uid' => $group['uid'],
			]);

			$id = (int)$this->db->getLastInsertID(Table::ELEMENTS);

			foreach ($groupSiteIds as $siteId) {
				$this->insert(Table::ELEMENTS_SITES, [
					'elementId' => $id,
					'siteId' => $siteId,
					'title' => $group['name'],
					'enabled' => true,
					'dateCreated' => $group['dateCreated'],
					'dateUpdated' => $group['dateUpdated'],
					'uid' => StringHelper::UUID(),
				]);
			}

			// The group label is what the group says on each site
			$appearance = self::decode($group['appearance']);
			$triggerLabel = is_string($appearance['triggerLabel'] ?? null) ? $appearance['triggerLabel'] : '';
			unset($appearance['triggerLabel']);

			$this->insert(self::GROUPS, [
				'id' => $id,
				'sortOrder' => ++$sortOrder,
				'appearance' => Json::encode($appearance),
				'rules' => $group['rules'],
				'siteTargeting' => Json::encode($oldSiteId === null
					? ['allSites' => true, 'siteGroups' => [], 'languages' => [], 'sites' => []]
					: ['allSites' => false, 'siteGroups' => [], 'languages' => [], 'sites' => [$siteUids[$oldSiteId]]]),
				'textTranslationMethod' => Field::TRANSLATION_METHOD_LANGUAGE,
				'valueTranslationMethod' => Field::TRANSLATION_METHOD_NONE,
				'dateCreated' => $group['dateCreated'],
				'dateUpdated' => $group['dateUpdated'],
			]);

			foreach ($groupSiteIds as $siteId) {
				$this->insert(self::GROUPS_SITES, [
					'groupId' => $id,
					'siteId' => $siteId,
					'triggerLabel' => $triggerLabel,
				]);
			}

			foreach ($buttons as $button) {
				if ((int)$button['groupId'] !== (int)$group['id']) {
					continue;
				}

				// The colors stay with the button, the options go with what it says on each site
				$settings = self::decode($button['settings']);
				$options = is_array($settings['options'] ?? null) ? $settings['options'] : [];

				$this->insert(self::BUTTONS, [
					'id' => (int)$button['id'],
					'groupId' => $id,
					'sortOrder' => $button['sortOrder'],
					'enabled' => (bool)$button['enabled'],
					'type' => $button['type'],
					'icon' => $button['icon'],
					'settings' => Json::encode([
						'backgroundColor' => $settings['backgroundColor'] ?? '',
						'iconColor' => $settings['iconColor'] ?? '',
					]),
					'dateCreated' => $button['dateCreated'],
					'dateUpdated' => $button['dateUpdated'],
					'uid' => $button['uid'],
				]);

				foreach ($groupSiteIds as $siteId) {
					$this->insert(self::BUTTONS_SITES, [
						'buttonId' => (int)$button['id'],
						'siteId' => $siteId,
						'label' => $button['label'],
						'value' => $button['value'],
						'options' => Json::encode($options),
					]);
				}
			}
		}

		// The buttons kept their IDs, which the database's own count has to catch up with on PostgreSQL
		if ($this->db->getIsPgsql() && $buttons !== []) {
			$this->execute(sprintf(
				"SELECT setval(pg_get_serial_sequence('%s', 'id'), (SELECT MAX([[id]]) FROM %s))",
				$this->db->getSchema()->getRawTableName(self::BUTTONS),
				self::BUTTONS,
			));
		}

		// Every group has moved
		$this->dropTable(self::BUTTONS_BEFORE);
		$this->dropTable(self::GROUPS_BEFORE);

		return true;
	}

	public function safeDown(): bool
	{
		echo "m261218_100000_groups_as_elements cannot be reverted.\n";

		return false;
	}

	/**
	 * @return bool Whether the plugin is being updated from a version before groups were elements. Craft has the
	 *   schema version of the one it's updated from on record until its migrations have run, those of a run that
	 *   stopped partway included.
	 */
	public static function isUpdateFromBefore(): bool
	{
		$schemaVersion = Craft::$app->getPlugins()->getStoredPluginInfo(Plugin::HANDLE)['schemaVersion'] ?? null;

		return is_string($schemaVersion) && version_compare($schemaVersion, self::SCHEMA_VERSION, '<');
	}

	/**
	 * The tables as {@see Install} had them when groups became elements.
	 */
	private function createTables(): void
	{
		$this->createTable(self::GROUPS, [
			'id' => $this->integer()->notNull(),
			'sortOrder' => $this->smallInteger()->unsigned(),
			'appearance' => $this->text(),
			'rules' => $this->text(),
			'siteTargeting' => $this->text(),
			'textTranslationMethod' => $this->string(20)->notNull()->defaultValue(Field::TRANSLATION_METHOD_SITE),
			'valueTranslationMethod' => $this->string(20)->notNull()->defaultValue(Field::TRANSLATION_METHOD_SITE),
			'dateCreated' => $this->dateTime()->notNull(),
			'dateUpdated' => $this->dateTime()->notNull(),
			'PRIMARY KEY([[id]])',
		]);

		$this->createTable(self::GROUPS_SITES, [
			'id' => $this->primaryKey(),
			'groupId' => $this->integer()->notNull(),
			'siteId' => $this->integer()->notNull(),
			'triggerLabel' => $this->string(),
			'dateCreated' => $this->dateTime()->notNull(),
			'dateUpdated' => $this->dateTime()->notNull(),
			'uid' => $this->uid(),
		]);

		$this->createTable(self::BUTTONS, [
			'id' => $this->primaryKey(),
			'groupId' => $this->integer()->notNull(),
			'sortOrder' => $this->smallInteger()->unsigned(),
			'enabled' => $this->boolean()->notNull()->defaultValue(true),
			'type' => $this->string()->notNull(),
			'icon' => $this->string(),
			'settings' => $this->text(),
			'dateCreated' => $this->dateTime()->notNull(),
			'dateUpdated' => $this->dateTime()->notNull(),
			'uid' => $this->uid(),
		]);

		$this->createTable(self::BUTTONS_SITES, [
			'id' => $this->primaryKey(),
			'buttonId' => $this->integer()->notNull(),
			'siteId' => $this->integer()->notNull(),
			'label' => $this->string(),
			'value' => $this->text(),
			'options' => $this->text(),
			'dateCreated' => $this->dateTime()->notNull(),
			'dateUpdated' => $this->dateTime()->notNull(),
			'uid' => $this->uid(),
		]);

		$this->createIndex(null, self::GROUPS, ['sortOrder']);
		$this->createIndex(null, self::GROUPS_SITES, ['groupId', 'siteId'], true);
		$this->createIndex(null, self::BUTTONS, ['groupId', 'sortOrder']);
		$this->createIndex(null, self::BUTTONS_SITES, ['buttonId', 'siteId'], true);

		$this->addForeignKey(null, self::GROUPS, ['id'], Table::ELEMENTS, ['id'], 'CASCADE', null);
		$this->addForeignKey(null, self::GROUPS_SITES, ['groupId'], self::GROUPS, ['id'], 'CASCADE', null);
		$this->addForeignKey(null, self::GROUPS_SITES, ['siteId'], Table::SITES, ['id'], 'CASCADE', 'CASCADE');
		$this->addForeignKey(null, self::BUTTONS, ['groupId'], self::GROUPS, ['id'], 'CASCADE', null);
		$this->addForeignKey(null, self::BUTTONS_SITES, ['buttonId'], self::BUTTONS, ['id'], 'CASCADE', null);
		$this->addForeignKey(null, self::BUTTONS_SITES, ['siteId'], Table::SITES, ['id'], 'CASCADE', 'CASCADE');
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
