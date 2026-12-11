<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Enums;

/**
 * What the string-backed enums share: a translated label per case, and the cases as select options.
 */
trait HasOptions
{
	/**
	 * @return array<string, string> The cases' translated labels by value, in the order they're declared
	 */
	public static function options(): array
	{
		$options = [];

		foreach (self::cases() as $case) {
			$options[$case->value] = $case->label();
		}

		return $options;
	}

	/**
	 * @return list<string>
	 */
	public static function values(): array
	{
		return array_column(self::cases(), 'value');
	}
}
