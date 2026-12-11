<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Enums;

use ContentReactor\FabMenu\Plugin;
use Craft;

/**
 * Which screens a group is shown on.
 */
enum Device: string
{
	use HasOptions;

	case All = 'all';
	case Desktop = 'desktop';
	case Mobile = 'mobile';

	public function label(): string
	{
		return match ($this) {
			self::All => Craft::t(Plugin::HANDLE, 'All devices'),
			self::Desktop => Craft::t(Plugin::HANDLE, 'Desktop only'),
			self::Mobile => Craft::t(Plugin::HANDLE, 'Mobile only'),
		};
	}
}
