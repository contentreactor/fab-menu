<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Events;

use yii\base\Event;

/**
 * Lets other plugins and modules add their own icons, or replace the built-in ones.
 */
class RegisterIconsEvent extends Event
{
	/**
	 * @var array<string, string> Icons by handle: the SVG markup, or the path of an SVG file.
	 *   Draw them with `currentColor`, so buttons can color them.
	 */
	public array $icons = [];
}
