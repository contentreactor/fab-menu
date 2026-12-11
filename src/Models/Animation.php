<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Models;

/**
 * An effect a group can ask for attention with: one of the plugin's own, or one that was registered.
 *
 * @see \ContentReactor\FabMenu\Services\Animations
 */
final class Animation
{
	/**
	 * @param string $handle What a group stores
	 * @param string $label What the effect is called where it is picked
	 * @param bool $pro Whether the effect comes with the Pro edition. Only some of the plugin's own do.
	 * @param string|null $keyframes The name of the `@keyframes` of one run, for an effect that was registered.
	 *   `null` for the plugin's own, whose keyframes its stylesheet has.
	 * @param string|null $css The CSS those keyframes are in, or the path of a file with it, to print wherever a
	 *   group with the effect is shown. `null` for keyframes the site's stylesheet has.
	 */
	public function __construct(
		public readonly string $handle,
		public readonly string $label,
		public readonly bool $pro = false,
		public readonly ?string $keyframes = null,
		public readonly ?string $css = null,
	) {
	}

	/**
	 * @return bool Whether the effect was registered, by a module or another plugin
	 */
	public function isRegistered(): bool
	{
		return $this->keyframes !== null;
	}
}
