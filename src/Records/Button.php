<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Records;

use ContentReactor\FabMenu\migrations\Install;
use craft\db\ActiveRecord;
use yii\db\ActiveQueryInterface;

/**
 * What every site shares of a button. What it says and does on each site is in {@see Install::BUTTONS_SITES}.
 *
 * @property int $id
 * @property int $groupId
 * @property int|null $sortOrder
 * @property bool $enabled
 * @property string $type
 * @property string|null $icon
 * @property string|null $settings JSON
 * @property string $dateCreated
 * @property string $dateUpdated
 * @property string $uid
 * @property-read Group $group
 */
class Button extends ActiveRecord
{
	public static function tableName(): string
	{
		return Install::BUTTONS;
	}

	public function getGroup(): ActiveQueryInterface
	{
		return $this->hasOne(Group::class, ['id' => 'groupId']);
	}
}
