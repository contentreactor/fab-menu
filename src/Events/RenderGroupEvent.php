<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Events;

use ContentReactor\FabMenu\Elements\Group;
use yii\base\Event;

/**
 * Raised once a group has been rendered for the front end, with its markup open to changes.
 */
class RenderGroupEvent extends Event
{
	public Group $group;

	/**
	 * @var string The group's markup, which is what gets printed
	 */
	public string $html = '';
}
