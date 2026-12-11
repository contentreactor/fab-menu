<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Enums;

use ContentReactor\FabMenu\Plugin;
use Craft;

/**
 * What a group's animation waits for.
 */
enum AnimationStart: string
{
	use HasOptions;

	case Shown = 'shown';
	case Idle = 'idle';

	public function label(): string
	{
		return match ($this) {
			self::Shown => Craft::t(Plugin::HANDLE, 'When the group appears'),
			self::Idle => Craft::t(Plugin::HANDLE, 'When the visitor is idle'),
		};
	}
}
