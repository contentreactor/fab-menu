<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Enums;

use ContentReactor\FabMenu\Plugin;
use Craft;

/**
 * What opens a menu.
 */
enum Trigger: string
{
	use HasOptions;

	case Click = 'click';
	case Hover = 'hover';

	public function label(): string
	{
		return match ($this) {
			self::Click => Craft::t(Plugin::HANDLE, 'Click or tap'),
			self::Hover => Craft::t(Plugin::HANDLE, 'Hover'),
		};
	}
}
