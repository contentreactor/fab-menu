<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\migrations;

use ContentReactor\FabMenu\Elements\Group;
use ContentReactor\FabMenu\Models\Button;
use ContentReactor\FabMenu\Records\{
	Button as ButtonRecord,
	Group as GroupRecord,
};
use craft\base\Field;
use craft\db\{
	Migration,
	Table,
};

/**
 * Groups are elements: Craft's `elements` and `elements_sites` tables have them, with their names and statuses, and
 * the plugin's tables what else there is to them. What all sites share is kept once, and what a group and its buttons
 * say on each site in a table of its own.
 */
class Install extends Migration
{
	/**
	 * @var string What every site shares of a group
	 * @see Group
	 * @see GroupRecord
	 */
	public const GROUPS = '{{%fabmenu_groups}}';

	/**
	 * @var string What a group says on each site, apart from its name, which is in Craft's `elements_sites`
	 */
	public const GROUPS_SITES = '{{%fabmenu_groups_sites}}';

	/**
	 * @var string What every site shares of a button
	 * @see Button
	 * @see ButtonRecord
	 */
	public const BUTTONS = '{{%fabmenu_buttons}}';

	/**
	 * @var string What a button says and does on each site
	 */
	public const BUTTONS_SITES = '{{%fabmenu_buttons_sites}}';

	public function safeUp(): bool
	{
		$this->createTables();
		$this->addIndexes();
		$this->addForeignKeys();

		return true;
	}

	public function safeDown(): bool
	{
		$this->dropTableIfExists(self::BUTTONS_SITES);
		$this->dropTableIfExists(self::BUTTONS);
		$this->dropTableIfExists(self::GROUPS_SITES);
		$this->dropTableIfExists(self::GROUPS);

		// What's left of the groups in Craft's own tables
		$this->delete(Table::ELEMENTS, ['type' => Group::class]);

		return true;
	}

	protected function createTables(): void
	{
		$this->archiveTableIfExists(self::GROUPS);
		$this->createTable(self::GROUPS, [
			// The element's ID
			'id' => $this->integer()->notNull(),
			'sortOrder' => $this->smallInteger()->unsigned(),
			// JSON, kept as text so every database Craft supports stores it the same way
			'appearance' => $this->text(),
			'rules' => $this->text(),
			'siteTargeting' => $this->text(),
			'textTranslationMethod' => $this->string(20)->notNull()->defaultValue(Field::TRANSLATION_METHOD_SITE),
			'valueTranslationMethod' => $this->string(20)->notNull()->defaultValue(Field::TRANSLATION_METHOD_SITE),
			'dateCreated' => $this->dateTime()->notNull(),
			'dateUpdated' => $this->dateTime()->notNull(),
			'PRIMARY KEY([[id]])',
		]);

		$this->archiveTableIfExists(self::GROUPS_SITES);
		$this->createTable(self::GROUPS_SITES, [
			'id' => $this->primaryKey(),
			'groupId' => $this->integer()->notNull(),
			'siteId' => $this->integer()->notNull(),
			'triggerLabel' => $this->string(),
			'dateCreated' => $this->dateTime()->notNull(),
			'dateUpdated' => $this->dateTime()->notNull(),
			'uid' => $this->uid(),
		]);

		$this->archiveTableIfExists(self::BUTTONS);
		$this->createTable(self::BUTTONS, [
			'id' => $this->primaryKey(),
			'groupId' => $this->integer()->notNull(),
			'sortOrder' => $this->smallInteger()->unsigned(),
			'enabled' => $this->boolean()->notNull()->defaultValue(true),
			'type' => $this->string()->notNull(),
			'icon' => $this->string(),
			// JSON: the button's colors
			'settings' => $this->text(),
			'dateCreated' => $this->dateTime()->notNull(),
			'dateUpdated' => $this->dateTime()->notNull(),
			'uid' => $this->uid(),
		]);

		$this->archiveTableIfExists(self::BUTTONS_SITES);
		$this->createTable(self::BUTTONS_SITES, [
			'id' => $this->primaryKey(),
			'buttonId' => $this->integer()->notNull(),
			'siteId' => $this->integer()->notNull(),
			'label' => $this->string(),
			'value' => $this->text(),
			// JSON: the options of the button's action
			'options' => $this->text(),
			'dateCreated' => $this->dateTime()->notNull(),
			'dateUpdated' => $this->dateTime()->notNull(),
			'uid' => $this->uid(),
		]);
	}

	protected function addIndexes(): void
	{
		$this->createIndex(null, self::GROUPS, ['sortOrder'], false);
		$this->createIndex(null, self::GROUPS_SITES, ['groupId', 'siteId'], true);
		$this->createIndex(null, self::BUTTONS, ['groupId', 'sortOrder'], false);
		$this->createIndex(null, self::BUTTONS_SITES, ['buttonId', 'siteId'], true);
	}

	protected function addForeignKeys(): void
	{
		$this->addForeignKey(null, self::GROUPS, ['id'], Table::ELEMENTS, ['id'], 'CASCADE', null);
		$this->addForeignKey(null, self::GROUPS_SITES, ['groupId'], self::GROUPS, ['id'], 'CASCADE', null);
		$this->addForeignKey(null, self::GROUPS_SITES, ['siteId'], Table::SITES, ['id'], 'CASCADE', 'CASCADE');
		$this->addForeignKey(null, self::BUTTONS, ['groupId'], self::GROUPS, ['id'], 'CASCADE', null);
		$this->addForeignKey(null, self::BUTTONS_SITES, ['buttonId'], self::BUTTONS, ['id'], 'CASCADE', null);
		$this->addForeignKey(null, self::BUTTONS_SITES, ['siteId'], Table::SITES, ['id'], 'CASCADE', 'CASCADE');
	}
}
