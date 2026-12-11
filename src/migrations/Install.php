<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\migrations;

use ContentReactor\FabMenu\Models\{
	Button,
	Group,
};
use ContentReactor\FabMenu\Records\{
	Button as ButtonRecord,
	Group as GroupRecord,
};
use craft\db\{
	Migration,
	Table,
};

class Install extends Migration
{
	/**
	 * @see Group
	 * @see GroupRecord
	 */
	public const GROUPS = '{{%fabmenu_groups}}';

	/**
	 * @see Button
	 * @see ButtonRecord
	 */
	public const BUTTONS = '{{%fabmenu_buttons}}';

	public function safeUp(): bool
	{
		$this->createTables();
		$this->addIndexes();
		$this->addForeignKeys();

		return true;
	}

	public function safeDown(): bool
	{
		$this->dropTableIfExists(self::BUTTONS);
		$this->dropTableIfExists(self::GROUPS);

		return true;
	}

	protected function createTables(): void
	{
		$this->archiveTableIfExists(self::GROUPS);
		$this->createTable(self::GROUPS, [
			'id' => $this->primaryKey(),
			'name' => $this->string()->notNull(),
			'enabled' => $this->boolean()->notNull()->defaultValue(true),
			// NULL for every site
			'siteId' => $this->integer()->null(),
			'sortOrder' => $this->smallInteger()->unsigned(),
			// JSON, kept as text so every database Craft supports stores it the same way
			'appearance' => $this->text(),
			'rules' => $this->text(),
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
			'value' => $this->text(),
			'label' => $this->string(),
			'icon' => $this->string(),
			'settings' => $this->text(),
			'dateCreated' => $this->dateTime()->notNull(),
			'dateUpdated' => $this->dateTime()->notNull(),
			'uid' => $this->uid(),
		]);
	}

	protected function addIndexes(): void
	{
		$this->createIndex(null, self::GROUPS, ['sortOrder'], false);
		$this->createIndex(null, self::GROUPS, ['siteId'], false);
		$this->createIndex(null, self::BUTTONS, ['groupId', 'sortOrder'], false);
	}

	protected function addForeignKeys(): void
	{
		$this->addForeignKey(null, self::GROUPS, ['siteId'], Table::SITES, ['id'], 'CASCADE', 'CASCADE');
		$this->addForeignKey(null, self::BUTTONS, ['groupId'], self::GROUPS, ['id'], 'CASCADE', 'CASCADE');
	}
}
