<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Events;

use ContentReactor\FabMenu\Elements\Group;
use craft\events\CancelableEvent;

/**
 * Raised around saving and deleting a group. Setting `isValid` to `false` before either stops it.
 */
class GroupEvent extends CancelableEvent
{
	public Group $group;

	/**
	 * @var bool Whether the group is being saved for the first time
	 */
	public bool $isNew = false;
}
