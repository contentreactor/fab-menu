<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Enums;

use ContentReactor\FabMenu\Plugin;
use Craft;

/**
 * The outline of the buttons.
 */
enum Shape: string
{
	use HasOptions;

	case Circle = 'circle';
	case Rounded = 'rounded';
	case Square = 'square';

	public function label(): string
	{
		return match ($this) {
			self::Circle => Craft::t(Plugin::HANDLE, 'Circle'),
			self::Rounded => Craft::t(Plugin::HANDLE, 'Rounded'),
			self::Square => Craft::t(Plugin::HANDLE, 'Square'),
		};
	}
}
