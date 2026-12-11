<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Enums;

use ContentReactor\FabMenu\Plugin;
use Craft;

/**
 * Whether a group's buttons sit behind a main button or are all shown at once.
 */
enum Layout: string
{
	use HasOptions;

	case Menu = 'menu';
	case Stack = 'stack';

	public function label(): string
	{
		return match ($this) {
			self::Menu => Craft::t(Plugin::HANDLE, 'Menu behind a main button'),
			self::Stack => Craft::t(Plugin::HANDLE, 'All buttons visible'),
		};
	}
}
