<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Enums;

use ContentReactor\FabMenu\Plugin;
use Craft;

/**
 * Where on the screen a group sits: in a corner, or in the middle of one of the sides.
 */
enum Position: string
{
	use HasOptions;

	case BottomRight = 'bottom-right';
	case Bottom = 'bottom';
	case BottomLeft = 'bottom-left';
	case Right = 'right';
	case Left = 'left';
	case TopRight = 'top-right';
	case Top = 'top';
	case TopLeft = 'top-left';

	public function label(): string
	{
		return match ($this) {
			self::BottomRight => Craft::t(Plugin::HANDLE, 'Bottom right'),
			self::Bottom => Craft::t(Plugin::HANDLE, 'Bottom'),
			self::BottomLeft => Craft::t(Plugin::HANDLE, 'Bottom left'),
			self::Right => Craft::t(Plugin::HANDLE, 'Right'),
			self::Left => Craft::t(Plugin::HANDLE, 'Left'),
			self::TopRight => Craft::t(Plugin::HANDLE, 'Top right'),
			self::Top => Craft::t(Plugin::HANDLE, 'Top'),
			self::TopLeft => Craft::t(Plugin::HANDLE, 'Top left'),
		};
	}

	/**
	 * @return bool Whether the position is centered between the left and the right, where a distance from the side means nothing
	 */
	public function isCentered(): bool
	{
		return $this === self::Top || $this === self::Bottom;
	}

	/**
	 * @return bool Whether the position is halfway down the screen, where a distance from the top or bottom means nothing
	 */
	public function isMiddle(): bool
	{
		return $this === self::Left || $this === self::Right;
	}
}
