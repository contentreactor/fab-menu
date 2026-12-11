<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Helpers;

use craft\validators\ColorValidator;

/**
 * Colors as the control panel posts them, which is without the `#` its color fields show beside the input.
 */
final class Color
{
	/**
	 * @return string The color the way it is stored: `#rrggbb` for anything that could be a hex color, and
	 *   blank for no color at all. Whether it really is a color is for validation to say.
	 */
	public static function normalize(mixed $value): string
	{
		if (!is_scalar($value)) {
			return '';
		}

		$value = trim((string)$value);

		return $value === '' ? '' : ColorValidator::normalizeColor($value);
	}
}
