<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Enums;

use ContentReactor\FabMenu\Plugin;
use Craft;

/**
 * How large the buttons are.
 */
enum Size: string
{
	use HasOptions;

	case Small = 'small';
	case Medium = 'medium';
	case Large = 'large';

	public function label(): string
	{
		return match ($this) {
			self::Small => Craft::t(Plugin::HANDLE, 'Small'),
			self::Medium => Craft::t(Plugin::HANDLE, 'Medium'),
			self::Large => Craft::t(Plugin::HANDLE, 'Large'),
		};
	}
}
