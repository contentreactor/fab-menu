<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Records;

use ContentReactor\FabMenu\migrations\Install;
use craft\db\ActiveRecord;
use yii\db\ActiveQueryInterface;

/**
 * @property int $id
 * @property string $name
 * @property bool $enabled
 * @property int|null $siteId
 * @property int|null $sortOrder
 * @property string|null $appearance JSON
 * @property string|null $rules JSON
 * @property string $dateCreated
 * @property string $dateUpdated
 * @property string $uid
 * @property-read Button[] $buttons
 */
class Group extends ActiveRecord
{
	public static function tableName(): string
	{
		return Install::GROUPS;
	}

	public function getButtons(): ActiveQueryInterface
	{
		return $this->hasMany(Button::class, ['groupId' => 'id'])->orderBy(['sortOrder' => SORT_ASC, 'id' => SORT_ASC]);
	}
}
