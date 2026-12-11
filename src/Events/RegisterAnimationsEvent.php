<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Events;

use yii\base\Event;

/**
 * Lets other plugins and modules add their own attention animations, on either edition.
 */
class RegisterAnimationsEvent extends Event
{
	/**
	 * @var array<string, string|array{label?: string, keyframes?: string, css?: string}> Effects by handle: the
	 *   label, or the label with the name of the effect's `@keyframes` (`crfab-` and the handle unless said
	 *   otherwise) and the CSS they are in, as CSS or as the path of a file. The plugin's own effects are not in
	 *   here, and their handles are taken.
	 */
	public array $animations = [];
}
