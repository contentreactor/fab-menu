<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Models;

use ContentReactor\FabMenu\Enums\{
	AnimationStart,
	AnimationTarget,
	Direction,
	LabelMode,
	Layout,
	Position,
	Shadow,
	Shape,
	Size,
	Trigger,
};
use ContentReactor\FabMenu\Helpers\Color;
use ContentReactor\FabMenu\Plugin;
use Craft;
use craft\base\Model;
use craft\validators\ColorValidator;

/**
 * How a group looks and where it sits. Stored with the group, as JSON.
 */
class Appearance extends Model
{
	public string $position = 'bottom-right';

	/** Distance from the side of the screen, in pixels. Not for the positions that are centered between the sides. */
	public int $offsetX = 24;

	/** Distance from the top or bottom of the screen, in pixels. Not for the positions halfway down the screen. */
	public int $offsetY = 24;

	/** Whether the group sits on mobile where it sits on desktop. Off for a group with a place of its own there. */
	public bool $mobileFollowsDesktop = true;

	/** Where the group sits on mobile, unless mobile follows desktop */
	public string $mobilePosition = 'bottom-right';

	/** Which way the buttons run on mobile, likewise */
	public string $mobileDirection = 'vertical';

	/** Distance from the side of the screen on mobile, in pixels, likewise */
	public int $mobileOffsetX = 16;

	/** Distance from the top or bottom of the screen on mobile, in pixels, likewise */
	public int $mobileOffsetY = 16;
	public string $layout = 'menu';
	public string $trigger = 'click';
	public string $direction = 'vertical';
	public string $size = 'medium';
	public string $shape = 'circle';
	public string $labelMode = 'hover';
	/** The effect of the animation that asks for attention */
	public string $animation = 'none';

	/** Which buttons of a group that shows them all take part. A menu moves its main button. */
	public string $animationTarget = 'all';

	/** How long one run of the animation takes, in seconds */
	public float $animationDuration = 1.0;

	/** How far the animation goes, as a percentage of what the effect does by itself */
	public int $animationStrength = 100;

	/** The rest between two runs, in seconds */
	public float $animationPause = 2.0;

	/** How many runs there are. 0 for an animation that keeps going. */
	public int $animationRuns = 0;

	/** What the animation waits for */
	public string $animationStart = 'shown';

	/** Seconds the group has been on the screen, or the visitor has done nothing, before the first run */
	public int $animationWait = 0;

	/** Whether the animation stops for good once the visitor has opened the menu or pressed a button */
	public bool $animationStopOnUse = false;
	public string $backgroundColor = '#1d4ed8';
	public string $iconColor = '#ffffff';
	public string $labelBackgroundColor = '#111827';
	public string $labelColor = '#ffffff';

	/** The icon of the main button a menu sits behind */
	public string $triggerIcon = 'chat';

	/**
	 * The group's name on the site, e.g. "Contact us": what screen readers call it, and the label of its main button
	 * where it is a menu. Its skip link goes by the group's own name, and only by this where the group has none.
	 */
	public string $triggerLabel = '';

	/** How much of a shadow the buttons cast, see {@see Shadow} */
	public string $shadow = 'medium';
	public string $shadowColor = '#000000';

	/** The width of the line around each button, in pixels. 0 for none. */
	public int $outlineWidth = 0;

	/** The color of that line. Buttons can have one of their own. */
	public string $outlineColor = '#ffffff';
	public int $zIndex = 99_999;

	/**
	 * @var string[] The attributes that hold a color
	 */
	public const COLORS = ['backgroundColor', 'iconColor', 'labelBackgroundColor', 'labelColor', 'shadowColor', 'outlineColor'];

	/**
	 * @var string[] What the Attention Animation Designer of the Pro edition adds to an effect. Lite plays its
	 *   effects the way these stand by default.
	 */
	public const DESIGN = [
		'animationTarget',
		'animationDuration',
		'animationStrength',
		'animationPause',
		'animationRuns',
		'animationStart',
		'animationWait',
		'animationStopOnUse',
	];

	/**
	 * @var array<string, string> The attributes that place a group, each with the one that places it on mobile
	 */
	public const PLACEMENT = [
		'position' => 'mobilePosition',
		'direction' => 'mobileDirection',
		'offsetX' => 'mobileOffsetX',
		'offsetY' => 'mobileOffsetY',
	];

	/**
	 * @param array<string, mixed> $config As stored
	 */
	public function __construct($config = [])
	{
		if (array_key_exists('shadow', $config)) {
			$config['shadow'] = self::normalizeShadow($config['shadow']);
		}

		parent::__construct($config);
	}

	/**
	 * @param array<string, mixed> $values
	 * @param bool $safeOnly
	 */
	public function setAttributes($values, $safeOnly = true): void
	{
		// The control panel's color fields post `1d4ed8` for `#1d4ed8`
		foreach (self::COLORS as $color) {
			if (array_key_exists($color, $values)) {
				$values[$color] = Color::normalize($values[$color]);
			}
		}

		if (array_key_exists('shadow', $values)) {
			$values['shadow'] = self::normalizeShadow($values['shadow']);
		}

		parent::setAttributes($values, $safeOnly);
	}

	public function getPosition(): Position
	{
		return Position::tryFrom($this->position) ?? Position::BottomRight;
	}

	public function getLayout(): Layout
	{
		return Layout::tryFrom($this->layout) ?? Layout::Menu;
	}

	public function getTrigger(): Trigger
	{
		return Trigger::tryFrom($this->trigger) ?? Trigger::Click;
	}

	public function getDirection(): Direction
	{
		return Direction::tryFrom($this->direction) ?? Direction::Vertical;
	}

	public function getMobilePosition(): Position
	{
		return Position::tryFrom($this->mobilePosition) ?? Position::BottomRight;
	}

	public function getMobileDirection(): Direction
	{
		return Direction::tryFrom($this->mobileDirection) ?? Direction::Vertical;
	}

	/**
	 * @return bool Whether the group sits somewhere else on mobile than on desktop. A group that is told not to
	 *   follow desktop, and then placed the same, doesn't.
	 */
	public function hasMobilePlacement(): bool
	{
		if ($this->mobileFollowsDesktop) {
			return false;
		}

		foreach (self::PLACEMENT as $desktop => $mobile) {
			if ($this->$desktop !== $this->$mobile) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param bool $mobile Whether the screen is a mobile one
	 * @return static The appearance with one placement, the one for that kind of screen: what a preview shows,
	 *   which is of one screen at a time
	 */
	public function forScreen(bool $mobile): static
	{
		$appearance = clone $this;

		if ($mobile && !$this->mobileFollowsDesktop) {
			foreach (self::PLACEMENT as $desktop => $attribute) {
				$appearance->$desktop = $this->$attribute;
			}
		}

		$appearance->mobileFollowsDesktop = true;

		return $appearance;
	}

	public function getLabelMode(): LabelMode
	{
		return LabelMode::tryFrom($this->labelMode) ?? LabelMode::Hover;
	}

	public function getShadow(): Shadow
	{
		return Shadow::tryFrom($this->shadow) ?? Shadow::Medium;
	}

	/**
	 * @return Animation|null The effect of the group's animation. `null` for a group without one, and for an
	 *   effect that isn't registered (any more).
	 */
	public function getAnimation(): ?Animation
	{
		return Plugin::getInstance()->getAnimations()->getAnimation($this->animation);
	}

	public function getAnimationTarget(): AnimationTarget
	{
		return AnimationTarget::tryFrom($this->animationTarget) ?? AnimationTarget::All;
	}

	public function getAnimationStart(): AnimationStart
	{
		return AnimationStart::tryFrom($this->animationStart) ?? AnimationStart::Shown;
	}

	/**
	 * @return bool Whether the animation is more than Lite plays: an effect that comes with Pro, or a design of
	 *   its own
	 */
	public function hasProAnimation(): bool
	{
		$animation = $this->getAnimation();

		if ($animation === null) {
			return false;
		}

		if ($animation->pro) {
			return true;
		}

		$defaults = new self();

		foreach (self::DESIGN as $attribute) {
			if ($this->$attribute != $defaults->$attribute) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @return Animation|null The effect the site plays, which is where the editions differ: Lite leaves out the
	 *   ones that come with Pro. Those stay stored, and are played again on Pro.
	 */
	public function getAnimationInForce(): ?Animation
	{
		$animation = $this->getAnimation();

		return $animation !== null && $animation->pro && !Plugin::getInstance()->isPro() ? null : $animation;
	}

	/**
	 * @return array<string, mixed>|null The animation's design, for the script that directs it. `null` where
	 *   there is nothing to direct: no animation, or one of the plugin's own effects on Lite, which the
	 *   stylesheet plays by itself.
	 *
	 *   An effect that was registered has no loop in the stylesheet, so the script directs it on both editions:
	 *   by the group's design on Pro, and as it comes on Lite, where the designer is out of reach.
	 */
	public function getAnimationDesign(): ?array
	{
		$animation = $this->getAnimationInForce();

		if ($animation === null) {
			return null;
		}

		$pro = Plugin::getInstance()->isPro();

		if (!$pro && !$animation->isRegistered()) {
			return null;
		}

		$design = $pro ? $this : new self();

		return [
			'target' => $design->getAnimationTarget()->value,
			'duration' => (int)round($design->animationDuration * 1_000),
			'pause' => (int)round($design->animationPause * 1_000),
			'runs' => $design->animationRuns,
			'start' => $design->getAnimationStart()->value,
			'wait' => $design->animationWait,
			'stopOnUse' => $design->animationStopOnUse,
		];
	}

	/**
	 * @return int The width and height of a button, in pixels
	 */
	public function getButtonSize(): int
	{
		return match (Size::tryFrom($this->size) ?? Size::Medium) {
			Size::Small => 44,
			Size::Medium => 56,
			Size::Large => 68,
		};
	}

	public function getShape(): Shape
	{
		return Shape::tryFrom($this->shape) ?? Shape::Circle;
	}

	/**
	 * @return string The buttons' `border-radius`
	 */
	public function getRadius(): string
	{
		return match ($this->getShape()) {
			Shape::Circle => '50%',
			Shape::Rounded => '28%',
			Shape::Square => '0',
		};
	}

	/**
	 * @return string The labels' `border-radius`: square buttons come with square labels
	 */
	public function getLabelRadius(): string
	{
		return $this->getShape() === Shape::Square ? '0' : '6px';
	}

	/**
	 * @return string The size of a shadow, from what was stored or posted for it. Groups from before there were sizes
	 *   say `true` or `false` for whether they had the one shadow there was, which is the medium one. Anything else
	 *   stays as it is, for validation to have its say.
	 */
	private static function normalizeShadow(mixed $value): string
	{
		return match ($value) {
			true, 1, '1' => Shadow::Medium->value,
			false, 0, '0', '', null => Shadow::None->value,
			default => is_string($value) ? $value : Shadow::Medium->value,
		};
	}

	/**
	 * @return array<string, mixed> What is stored for the group
	 */
	public function toStorage(): array
	{
		return $this->toArray();
	}

	/**
	 * @return array<mixed>
	 */
	protected function defineRules(): array
	{
		return [
			[['triggerLabel'], 'trim'],
			[['position', 'mobilePosition'], 'in', 'range' => Position::values()],
			[['layout'], 'in', 'range' => Layout::values()],
			[['trigger'], 'in', 'range' => Trigger::values()],
			[['direction', 'mobileDirection'], 'in', 'range' => Direction::values()],
			[['size'], 'in', 'range' => Size::values()],
			[['shape'], 'in', 'range' => Shape::values()],
			[['labelMode'], 'in', 'range' => LabelMode::values()],
			[['shadow'], 'in', 'range' => Shadow::values()],
			[['outlineWidth'], 'integer', 'min' => 0, 'max' => 10],
			[['animation'], 'in', 'range' => static fn(): array => Plugin::getInstance()->getAnimations()->getHandles()],
			[['animationTarget'], 'in', 'range' => AnimationTarget::values()],
			[['animationStart'], 'in', 'range' => AnimationStart::values()],
			[['animationDuration'], 'number', 'min' => 0.2, 'max' => 5],
			[['animationPause'], 'number', 'min' => 0, 'max' => 60],
			[['animationStrength'], 'integer', 'min' => 25, 'max' => 200],
			[['animationRuns'], 'integer', 'min' => 0, 'max' => 50],
			[['animationWait'], 'integer', 'min' => 0, 'max' => 600],
			[['animationStopOnUse'], 'boolean'],
			[['offsetX', 'offsetY', 'mobileOffsetX', 'mobileOffsetY'], 'integer', 'min' => 0, 'max' => 1_000],
			[['zIndex'], 'integer', 'min' => 0, 'max' => 2_147_483_647],
			[self::COLORS, 'required'],
			[self::COLORS, ColorValidator::class],
			[['triggerIcon'], 'validateIcon'],
			[['triggerLabel'], 'string', 'max' => 100],
			[['mobileFollowsDesktop'], 'boolean'],
		];
	}

	public function validateIcon(string $attribute): void
	{
		if (!Plugin::getInstance()->getIcons()->hasIcon($this->$attribute)) {
			$this->addError($attribute, Craft::t(Plugin::HANDLE, '{value} is not an icon.', [
				'value' => $this->$attribute,
			]));
		}
	}

	/**
	 * @return array<string, string>
	 */
	public function attributeLabels(): array
	{
		return [
			'position' => Craft::t(Plugin::HANDLE, 'Position'),
			'offsetX' => Craft::t(Plugin::HANDLE, 'Distance from the side'),
			'offsetY' => Craft::t(Plugin::HANDLE, 'Distance from the top or bottom'),
			'mobileFollowsDesktop' => Craft::t(Plugin::HANDLE, 'Same position on mobile'),
			'mobilePosition' => Craft::t(Plugin::HANDLE, 'Position on mobile'),
			'mobileDirection' => Craft::t(Plugin::HANDLE, 'Direction on mobile'),
			'mobileOffsetX' => Craft::t(Plugin::HANDLE, 'Distance from the side on mobile'),
			'mobileOffsetY' => Craft::t(Plugin::HANDLE, 'Distance from the top or bottom on mobile'),
			'layout' => Craft::t(Plugin::HANDLE, 'Layout'),
			'trigger' => Craft::t(Plugin::HANDLE, 'Open the menu on'),
			'direction' => Craft::t(Plugin::HANDLE, 'Direction'),
			'size' => Craft::t(Plugin::HANDLE, 'Size'),
			'shape' => Craft::t(Plugin::HANDLE, 'Shape'),
			'labelMode' => Craft::t(Plugin::HANDLE, 'Show labels'),
			'animation' => Craft::t(Plugin::HANDLE, 'Attention animation'),
			'animationTarget' => Craft::t(Plugin::HANDLE, 'Buttons that move'),
			'animationDuration' => Craft::t(Plugin::HANDLE, 'Length of a run'),
			'animationStrength' => Craft::t(Plugin::HANDLE, 'Strength'),
			'animationPause' => Craft::t(Plugin::HANDLE, 'Pause between runs'),
			'animationRuns' => Craft::t(Plugin::HANDLE, 'Number of runs'),
			'animationStart' => Craft::t(Plugin::HANDLE, 'Start'),
			'animationWait' => Craft::t(Plugin::HANDLE, 'Wait before the first run'),
			'animationStopOnUse' => Craft::t(Plugin::HANDLE, 'Stop once the group has been used'),
			'backgroundColor' => Craft::t(Plugin::HANDLE, 'Button color'),
			'iconColor' => Craft::t(Plugin::HANDLE, 'Icon color'),
			'labelBackgroundColor' => Craft::t(Plugin::HANDLE, 'Label color'),
			'labelColor' => Craft::t(Plugin::HANDLE, 'Label text color'),
			'triggerIcon' => Craft::t(Plugin::HANDLE, 'Main button icon'),
			'triggerLabel' => Craft::t(Plugin::HANDLE, 'Group label'),
			'shadow' => Craft::t(Plugin::HANDLE, 'Shadow'),
			'shadowColor' => Craft::t(Plugin::HANDLE, 'Shadow color'),
			'outlineWidth' => Craft::t(Plugin::HANDLE, 'Outline'),
			'outlineColor' => Craft::t(Plugin::HANDLE, 'Outline color'),
			'zIndex' => Craft::t(Plugin::HANDLE, 'Stacking order'),
		];
	}
}
