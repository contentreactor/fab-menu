<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Enums;

use ContentReactor\FabMenu\Plugin;
use Craft;

/**
 * When the buttons' labels are shown.
 */
enum LabelMode: string
{
	use HasOptions;

	case Hover = 'hover';
	case Always = 'always';
	case Never = 'never';

	public function label(): string
	{
		return match ($this) {
			self::Hover => Craft::t(Plugin::HANDLE, 'On hover'),
			self::Always => Craft::t(Plugin::HANDLE, 'Always'),
			self::Never => Craft::t(Plugin::HANDLE, 'Never'),
		};
	}
}
