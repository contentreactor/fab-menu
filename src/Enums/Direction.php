<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Enums;

use ContentReactor\FabMenu\Plugin;
use Craft;

/**
 * Which way a group's buttons run.
 */
enum Direction: string
{
	use HasOptions;

	case Vertical = 'vertical';
	case Horizontal = 'horizontal';

	public function label(): string
	{
		return match ($this) {
			self::Vertical => Craft::t(Plugin::HANDLE, 'Vertical'),
			self::Horizontal => Craft::t(Plugin::HANDLE, 'Horizontal'),
		};
	}
}
