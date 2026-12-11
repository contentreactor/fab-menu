<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Enums;

use ContentReactor\FabMenu\Plugin;
use Craft;

/**
 * How a group's URI patterns are applied.
 */
enum UriMode: string
{
	use HasOptions;

	case All = 'all';
	case Include = 'include';
	case Exclude = 'exclude';

	public function label(): string
	{
		return match ($this) {
			self::All => Craft::t(Plugin::HANDLE, 'Every page'),
			self::Include => Craft::t(Plugin::HANDLE, 'Only the pages listed'),
			self::Exclude => Craft::t(Plugin::HANDLE, 'Every page except those listed'),
		};
	}
}
