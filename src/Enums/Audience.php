<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Enums;

use ContentReactor\FabMenu\Plugin;
use Craft;

/**
 * Which visitors a group is shown to.
 */
enum Audience: string
{
	use HasOptions;

	case Everyone = 'everyone';
	case Guests = 'guests';
	case LoggedIn = 'loggedIn';

	public function label(): string
	{
		return match ($this) {
			self::Everyone => Craft::t(Plugin::HANDLE, 'Everyone'),
			self::Guests => Craft::t(Plugin::HANDLE, 'Guests only'),
			self::LoggedIn => Craft::t(Plugin::HANDLE, 'Logged-in users only'),
		};
	}
}
