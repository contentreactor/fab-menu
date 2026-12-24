<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Records;

use ContentReactor\FabMenu\migrations\Install;
use craft\db\ActiveRecord;
use yii\db\ActiveQueryInterface;

/**
 * What every site shares of a group. Its ID is the group element's.
 *
 * @property int $id
 * @property int|null $sortOrder
 * @property string|null $appearance JSON
 * @property string|null $rules JSON
 * @property string|null $siteTargeting JSON
 * @property string $textTranslationMethod
 * @property string $valueTranslationMethod
 * @property string $dateCreated
 * @property string $dateUpdated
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
