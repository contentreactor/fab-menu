<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Events;

use ContentReactor\FabMenu\Elements\Group;
use ContentReactor\FabMenu\Models\RequestContext;
use yii\base\Event;

/**
 * Raised once a group's own rules have decided whether it is shown for a request, with the verdict open to changes.
 */
class GroupVisibilityEvent extends Event
{
	public Group $group;

	public RequestContext $context;

	/**
	 * @var bool Whether the group is shown
	 */
	public bool $visible = true;
}
