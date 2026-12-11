<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Events;

use ContentReactor\FabMenu\Actions\ActionInterface;
use yii\base\Event;

/**
 * Lets other plugins and modules add their own button actions, or drop the built-in ones.
 */
class RegisterActionsEvent extends Event
{
	/**
	 * @var array<int|string, ActionInterface|class-string<ActionInterface>> Actions, as instances or class names.
	 *   The built-in ones are keyed by handle, so they can be replaced or unset.
	 */
	public array $actions = [];
}
