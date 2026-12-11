<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Services;

use ContentReactor\FabMenu\Events\RegisterAnimationsEvent;
use ContentReactor\FabMenu\Models\Animation;
use ContentReactor\FabMenu\Plugin;
use Craft;
use craft\helpers\Inflector;
use yii\base\Component;

/**
 * Collects the effects a group can ask for attention with.
 *
 * The plugin comes with eight, whose keyframes are in its stylesheet: three for both editions, and five that come
 * with Pro. Code can listen for {@see self::EVENT_REGISTER_ANIMATIONS} to add more, on either edition:
 *
 * ```php
 * use ContentReactor\FabMenu\Events\RegisterAnimationsEvent;
 * use ContentReactor\FabMenu\Services\Animations;
 * use yii\base\Event;
 *
 * Event::on(Animations::class, Animations::EVENT_REGISTER_ANIMATIONS, function(RegisterAnimationsEvent $event): void {
 *     $event->animations['flip'] = [
 *         'label' => 'Flip',
 *         'css' => '@keyframes crfab-flip { to { transform: rotateY(360deg); } }',
 *     ];
 * });
 * ```
 *
 * An effect that was registered is a set of `@keyframes` for one run, from rest and back to it. The script asks for
 * every run, so there is no loop to write. Lite plays it for a second out of every three. Pro has the designer
 * for it, like for the plugin's own.
 */
class Animations extends Component
{
	public const EVENT_REGISTER_ANIMATIONS = 'registerAnimations';

	/**
	 * @var string What a group without an animation stores
	 */
	public const NONE = 'none';

	/**
	 * @var string What an effect's handle looks like: lowercase letters and numbers, in words joined by hyphens
	 */
	public const HANDLE_PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

	/**
	 * @var string What the name of a set of keyframes looks like, which is what CSS takes for one
	 */
	private const KEYFRAMES_PATTERN = '/^-?[A-Za-z_][A-Za-z0-9_-]*$/';

	/**
	 * @var array<string, Animation>|null
	 */
	private ?array $animations = null;

	/**
	 * @var array<string, string|null> The CSS read so far, by handle
	 */
	private array $css = [];

	/**
	 * @return array<string, Animation> Every effect by handle: the plugin's own, then the ones that were registered
	 */
	public function getAllAnimations(): array
	{
		if ($this->animations !== null) {
			return $this->animations;
		}

		$animations = $this->ownAnimations();

		$event = new RegisterAnimationsEvent();
		$this->trigger(self::EVENT_REGISTER_ANIMATIONS, $event);

		foreach ($event->animations as $handle => $definition) {
			$animation = $this->define($handle, $definition, $animations);

			if ($animation !== null) {
				$animations[$animation->handle] = $animation;
			}
		}

		return $this->animations = $animations;
	}

	/**
	 * @return Animation|null The effect with a handle. `null` for none, and for one that isn't registered (any more).
	 */
	public function getAnimation(string $handle): ?Animation
	{
		return $this->getAllAnimations()[$handle] ?? null;
	}

	/**
	 * @return list<string> What a group can store as its animation: none, or the handle of an effect
	 */
	public function getHandles(): array
	{
		return [self::NONE, ...array_map('strval', array_keys($this->getAllAnimations()))];
	}

	/**
	 * @return list<array{label: string, value: string, disabled?: bool}> The effects as a select lists them on the
	 *   edition the plugin is on: the ones that can be picked first, then the ones that come with Pro, out of reach
	 */
	public function getOptions(): array
	{
		$pro = Plugin::getInstance()->isPro();
		$options = [['label' => Craft::t(Plugin::HANDLE, 'None'), 'value' => self::NONE]];
		$locked = [];

		foreach ($this->getAllAnimations() as $animation) {
			if ($animation->pro && !$pro) {
				$locked[] = [
					'label' => Craft::t(Plugin::HANDLE, '{effect} (Pro)', ['effect' => $animation->label]),
					'value' => $animation->handle,
					'disabled' => true,
				];
			} else {
				$options[] = ['label' => $animation->label, 'value' => $animation->handle];
			}
		}

		return [...$options, ...$locked];
	}

	/**
	 * @return string|null The CSS an effect that was registered comes with, read from its file where it is one.
	 *   `null` for the plugin's own effects, for ones whose keyframes the site's stylesheet has, and for a file
	 *   that isn't there.
	 */
	public function getCss(Animation $animation): ?string
	{
		if (array_key_exists($animation->handle, $this->css)) {
			return $this->css[$animation->handle];
		}

		$css = $animation->css;

		// Anything without a rule in it is a path, possibly an aliased one
		if ($css !== null && !str_contains($css, '{')) {
			$path = Craft::getAlias($css, false);

			if (is_string($path) && is_file($path)) {
				$css = (string)file_get_contents($path);
			} else {
				Craft::warning("The CSS of the animation “{$animation->handle}” is not at “{$css}”.", Plugin::HANDLE);
				$css = null;
			}
		}

		$css = $css !== null ? trim($css) : '';

		return $this->css[$animation->handle] = $css !== '' ? $css : null;
	}

	/**
	 * The effects the plugin comes with. Their keyframes are in `assets/Front/src/scss/_attention.scss`.
	 *
	 * @return array<string, Animation>
	 */
	protected function ownAnimations(): array
	{
		$animations = [];

		foreach ([
			'pulse' => [Craft::t(Plugin::HANDLE, 'Pulse'), false],
			'bounce' => [Craft::t(Plugin::HANDLE, 'Bounce'), false],
			'wiggle' => [Craft::t(Plugin::HANDLE, 'Wiggle'), false],
			'shake' => [Craft::t(Plugin::HANDLE, 'Shake'), true],
			'swing' => [Craft::t(Plugin::HANDLE, 'Swing'), true],
			'tada' => [Craft::t(Plugin::HANDLE, 'Tada'), true],
			'heartbeat' => [Craft::t(Plugin::HANDLE, 'Heartbeat'), true],
			'rubberband' => [Craft::t(Plugin::HANDLE, 'Rubber band'), true],
		] as $handle => [$label, $pro]) {
			$animations[$handle] = new Animation($handle, $label, $pro);
		}

		return $animations;
	}

	/**
	 * Reads what was registered under a handle. What can't be an effect is left out, with a word in the log,
	 * rather than taken to the page.
	 *
	 * @param array<string, Animation> $taken The effects there are already
	 */
	private function define(mixed $handle, mixed $definition, array $taken): ?Animation
	{
		if (!is_string($handle) || $handle === self::NONE || preg_match(self::HANDLE_PATTERN, $handle) !== 1) {
			Craft::warning('An animation was registered without a handle of lowercase letters, numbers and hyphens: ' . var_export($handle, true), Plugin::HANDLE);

			return null;
		}

		if (isset($taken[$handle])) {
			Craft::warning("The animation “{$handle}” was registered, but the plugin has one by that handle.", Plugin::HANDLE);

			return null;
		}

		if (is_string($definition)) {
			$definition = ['label' => $definition];
		}

		if (!is_array($definition)) {
			Craft::warning("The animation “{$handle}” was registered as something that is neither a label nor a list of what it is.", Plugin::HANDLE);

			return null;
		}

		$label = $definition['label'] ?? null;
		$keyframes = $definition['keyframes'] ?? 'crfab-' . $handle;
		$css = $definition['css'] ?? null;

		if (!is_string($keyframes) || strtolower($keyframes) === self::NONE || preg_match(self::KEYFRAMES_PATTERN, $keyframes) !== 1) {
			Craft::warning("The animation “{$handle}” was registered with keyframes whose name CSS wouldn’t take.", Plugin::HANDLE);

			return null;
		}

		return new Animation(
			handle: $handle,
			label: is_string($label) && trim($label) !== '' ? trim($label) : Inflector::humanize(str_replace('-', '_', $handle), true),
			keyframes: $keyframes,
			css: is_string($css) && trim($css) !== '' ? trim($css) : null,
		);
	}
}
