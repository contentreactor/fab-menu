<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Enums;

use ContentReactor\FabMenu\Plugin;
use Craft;

/**
 * Which buttons of a group that shows them all take part in its animation. A menu moves its main button.
 */
enum AnimationTarget: string
{
	use HasOptions;

	case All = 'all';
	case Sequence = 'sequence';
	case First = 'first';

	public function label(): string
	{
		return match ($this) {
			self::All => Craft::t(Plugin::HANDLE, 'Every button at once'),
			self::Sequence => Craft::t(Plugin::HANDLE, 'One button after another'),
			self::First => Craft::t(Plugin::HANDLE, 'The first button'),
		};
	}
}
