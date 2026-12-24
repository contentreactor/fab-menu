<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Enums;

use ContentReactor\FabMenu\Plugin;
use Craft;

/**
 * How much of a shadow the buttons cast.
 */
enum Shadow: string
{
	use HasOptions;

	case None = 'none';
	case Small = 'small';
	case Medium = 'medium';
	case Large = 'large';

	public function label(): string
	{
		return match ($this) {
			self::None => Craft::t(Plugin::HANDLE, 'None'),
			self::Small => Craft::t(Plugin::HANDLE, 'Small'),
			self::Medium => Craft::t(Plugin::HANDLE, 'Medium'),
			self::Large => Craft::t(Plugin::HANDLE, 'Large'),
		};
	}
}
