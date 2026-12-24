<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Services;

use ContentReactor\FabMenu\Elements\Group;
use ContentReactor\FabMenu\Enums\{
	Device,
	LabelMode,
	Shadow,
};
use ContentReactor\FabMenu\Events\RenderGroupEvent;
use ContentReactor\FabMenu\Models\{
	Animation,
	Appearance,
	Button,
	RequestContext,
};
use ContentReactor\FabMenu\Plugin;
use ContentReactor\FabMenu\Web\Assets\Front\FrontAsset;
use Craft;
use craft\helpers\StringHelper;
use craft\web\View;
use yii\base\Component;

/**
 * Turns groups into the markup the front end shows, and gets it onto the page.
 */
class Frontend extends Component
{
	/**
	 * Raised once a group has been rendered, with its markup open to changes.
	 */
	public const EVENT_AFTER_RENDER_GROUP = 'afterRenderGroup';

	/**
	 * @var string The site template that replaces the plugin's own markup for a group, where a project has one
	 */
	public const SITE_TEMPLATE = '_fab-menu/group';

	/**
	 * @var bool Whether the page being rendered got its groups already, e.g. from a template printing them itself
	 */
	private bool $rendered = false;

	/**
	 * Starts over for a new page, which is what makes {@see self::inject()} add the groups once per page.
	 */
	public function reset(): void
	{
		$this->rendered = false;
	}

	/**
	 * Adds the groups to the page being rendered, unless a template printed them already or the setting is off.
	 * Called at the end of the body of every front end page.
	 */
	public function inject(): void
	{
		$request = Craft::$app->getRequest();

		if (
			$this->rendered ||
			$request->getIsConsoleRequest() ||
			!$request->getIsSiteRequest() ||
			Craft::$app->getView()->getTemplateMode() !== View::TEMPLATE_MODE_SITE ||
			!Plugin::getInstance()->getSettings()->autoInject
		) {
			return;
		}

		echo $this->render();
	}

	/**
	 * @return string The markup of every group shown for the context, by default the current request's.
	 *   Their stylesheet and script are registered along the way.
	 */
	public function render(?RequestContext $context = null): string
	{
		$this->rendered = true;

		$groups = Plugin::getInstance()->getVisibility()->getVisibleGroups($context);

		if ($groups === []) {
			return '';
		}

		$this->registerAssets();

		return implode("\n", array_map($this->renderGroup(...), $groups));
	}

	/**
	 * @return string The markup of one group, whatever its rules say. Blank for groups with nothing to show.
	 */
	public function renderGroup(Group $group): string
	{
		$buttons = $group->getRenderableButtons();

		if ($buttons === []) {
			return '';
		}

		$view = Craft::$app->getView();
		$icons = Plugin::getInstance()->getIcons();
		$appearance = $group->getAppearance();
		$key = $group->uid ?? StringHelper::UUID();
		$itemsId = 'crfab-items-' . $key;

		if ($appearance->hasMobilePlacement()) {
			$this->registerMobileCss();
		}

		$animation = $appearance->getAnimationInForce();

		if ($animation !== null && $animation->isRegistered()) {
			$this->registerAnimationCss($animation);
		}

		$variables = [
			'group' => $group,
			'attributes' => $this->getGroupAttributes($group, $key),
			'itemsId' => $itemsId,
			'buttons' => array_map(fn(Button $button): array => [
				'button' => $button,
				'tag' => $button->getUrl() !== null ? 'a' : 'button',
				'attributes' => $this->getButtonAttributes($button, $appearance),
				'icon' => (string)$icons->getSvg($button->getIconHandle()),
				'label' => $button->getDisplayLabel(),
			], $buttons),
			'trigger' => $group->isMenu() ? [
				'attributes' => [
					'type' => 'button',
					// Where the group's skip link leads
					'id' => 'crfab-trigger-' . $key,
					'class' => ['crfab-button', 'crfab-trigger', 'crfab-button--label-' . $appearance->getLabelMode()->value],
					'aria' => [
						'expanded' => 'false',
						'controls' => $itemsId,
					],
				],
				'icon' => (string)$icons->getSvg($appearance->triggerIcon),
				'closeIcon' => (string)$icons->getSvg('close'),
				'label' => $this->getGroupLabel($group),
			] : null,
		];

		// A project's own markup wins over the plugin's, for the ones that want full control
		$html = $view->doesTemplateExist(self::SITE_TEMPLATE, View::TEMPLATE_MODE_SITE)
			? $view->renderTemplate(self::SITE_TEMPLATE, $variables, View::TEMPLATE_MODE_SITE)
			: $view->renderTemplate(Plugin::HANDLE . '/_frontend/group', $variables, View::TEMPLATE_MODE_CP);

		if ($this->hasEventHandlers(self::EVENT_AFTER_RENDER_GROUP)) {
			$event = new RenderGroupEvent(['group' => $group, 'html' => $html]);
			$this->trigger(self::EVENT_AFTER_RENDER_GROUP, $event);
			$html = $event->html;
		}

		return $html;
	}

	/**
	 * Registers the stylesheet and the script the groups need, and the bits of CSS that depend on the settings.
	 */
	public function registerAssets(): void
	{
		$view = Craft::$app->getView();
		$settings = Plugin::getInstance()->getSettings();

		$bundle = $view->getAssetManager()->getBundle(FrontAsset::class);

		if (!$settings->includeCss) {
			$bundle->css = [];
		}

		$view->registerAssetBundle(FrontAsset::class);

		// Media queries can't read custom properties, so the breakpoint is written out
		$desktop = $settings->mobileBreakpoint;
		$mobile = $desktop - 1;
		$view->registerCss(
			"@media (max-width:{$mobile}px){.crfab--desktop-only{display:none!important}}" .
			"@media (min-width:{$desktop}px){.crfab--mobile-only{display:none!important}}",
			[],
			'crfab-devices',
		);

		// What the script adds to the page works without the stylesheet too: a skip link that is out of sight
		// until it has the focus, and the room the groups need at the bottom of the screen. The skip link's look
		// is in the stylesheet.
		if ($settings->skipLink) {
			$view->registerCss(
				'.crfab-skip{position:fixed;top:12px;left:12px;z-index:2147483647}' .
				'.crfab-skip:not(:focus){width:1px;height:1px;margin:-1px;padding:0;overflow:hidden;clip-path:inset(50%);white-space:nowrap;border:0}' .
				'.crfab-skip[hidden]{display:none}',
				[],
				'crfab-skip',
			);
		}

		if ($settings->keepFocusVisible) {
			$view->registerCss(
				'html.crfab-clear{scroll-padding-bottom:var(--crfab-scroll-padding,var(--crfab-clearance))}',
				[],
				'crfab-clear',
			);
		}
	}

	/**
	 * Gives the page the rules that place a group one way on desktop and another on mobile, see
	 * {@see FrontAsset::MOBILE_CSS}. Once per page, and not for sites that bring their own stylesheet.
	 */
	/**
	 * Gives the page the CSS an effect that was registered comes with, which is where its keyframes are. Once per
	 * effect, however many groups have it, and not at all for sites that bring their own stylesheet.
	 */
	public function registerAnimationCss(Animation $animation): void
	{
		$plugin = Plugin::getInstance();

		if (!$plugin->getSettings()->includeCss) {
			return;
		}

		$css = $plugin->getAnimations()->getCss($animation);

		if ($css !== null) {
			Craft::$app->getView()->registerCss($css, [], 'crfab-animation-' . $animation->handle);
		}
	}

	public function registerMobileCss(): void
	{
		$settings = Plugin::getInstance()->getSettings();

		if (!$settings->includeCss) {
			return;
		}

		$css = @file_get_contents(FrontAsset::MOBILE_CSS);

		if ($css === false) {
			Craft::warning('The rules for groups with a place of their own on mobile are missing.', Plugin::HANDLE);

			return;
		}

		$desktop = $settings->mobileBreakpoint;
		$mobile = $desktop - 1;

		// The stylesheet has stand-ins where the breakpoint goes, as media queries can't read custom properties
		Craft::$app->getView()->registerCss(
			strtr(trim($css), ['111111px' => "{$desktop}px", '111110px' => "{$mobile}px"]),
			[],
			'crfab-mobile',
		);
	}

	/**
	 * What the front end script needs to know about a group. Everything in here is checked in the browser, so
	 * it keeps working when the page comes out of a static cache.
	 *
	 * @return array<string, mixed>
	 */
	public function getClientConfig(Group $group): array
	{
		$plugin = Plugin::getInstance();
		$appearance = $group->getAppearance();
		// Without its opening hours on Lite, which come with Pro
		$rules = $group->getRules()->inForce();
		$settings = $plugin->getSettings();
		$config = [];

		if ($group->isMenu()) {
			$config['trigger'] = $appearance->getTrigger()->value;
		}

		// An animation with a design is directed by the script, and so is an effect that was registered. The
		// plugin's own play by themselves on Lite.
		$design = $appearance->getAnimationDesign();

		if ($design !== null) {
			$config['attention'] = $design;
		}

		if ($rules->delay > 0) {
			$config['delay'] = $rules->delay;
		}

		if ($rules->scrollPercent > 0) {
			$config['scroll'] = $rules->scrollPercent;

			// Going away again above that point is what the script does unless told otherwise
			if (!$rules->hideOnScrollBack) {
				$config['scrollOnce'] = true;
			}
		}

		if ($rules->scheduled) {
			$config['schedule'] = [
				'days' => $rules->days,
				'from' => $rules->timeFrom,
				'to' => $rules->timeTo,
				// The hours are the site's, wherever the visitor is
				'timeZone' => Craft::$app->getTimeZone(),
			];
		}

		// Pushing clicks to the data layer comes with Pro. The button's own click event is there on both editions.
		if ($settings->trackClicks && $plugin->isPro()) {
			$config['track'] = $settings->dataLayerEvent;
		}

		// For keyboard users, who come to the groups last: a way to them from the top of the page, and room for them
		// at the bottom of the screen
		if ($settings->skipLink) {
			$config['skip'] = $this->getSkipLinkText($group);
		}

		if ($settings->keepFocusVisible) {
			$config['clear'] = true;
		}

		return $config;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getGroupAttributes(Group $group, ?string $key = null): array
	{
		$appearance = $group->getAppearance();
		$rules = $group->getRules()->inForce();
		$key ??= $group->uid ?? StringHelper::UUID();

		// A group with a place of its own on mobile says where it sits and which way it runs twice, once for each
		// kind of screen, in classes the page's media queries tell apart: see {@see self::registerMobileCss()}
		$mobile = $appearance->hasMobilePlacement();
		$desktop = $mobile ? 'crfab--d-' : 'crfab--';

		// The effect the edition plays, and on Pro how long and how far it goes
		$animation = $appearance->getAnimationInForce();
		$designed = $animation !== null && Plugin::getInstance()->isPro();
		$shadow = $appearance->getShadow();

		return [
			'id' => 'crfab-' . $key,
			'class' => array_values(array_filter([
				'crfab',
				$desktop . $appearance->getPosition()->value,
				$mobile ? 'crfab--m-' . $appearance->getMobilePosition()->value : null,
				'crfab--' . ($group->isMenu() ? 'menu' : 'stack'),
				$desktop . $appearance->getDirection()->value,
				$mobile ? 'crfab--m-' . $appearance->getMobileDirection()->value : null,
				'crfab--labels-' . $appearance->getLabelMode()->value,
				// One of the plugin's own effects is a class its stylesheet knows
				$animation !== null && !$animation->isRegistered() ? 'crfab--' . $animation->handle : null,
				$shadow !== Shadow::None ? 'crfab--shadow' : null,
				$shadow !== Shadow::None ? 'crfab--shadow-' . $shadow->value : null,
				$rules->getDevices() !== Device::All ? 'crfab--' . $rules->getDevices()->value . '-only' : null,
			])),
			// A stack is a group of buttons by that name. A menu has its name on its main button, and would have it
			// read out twice if the group had it too.
			...($group->isMenu() ? [] : [
				'role' => 'group',
				'aria' => [
					'label' => $this->getGroupLabel($group),
				],
			]),
			'style' => [
				'--crfab-bg' => $appearance->backgroundColor,
				'--crfab-fg' => $appearance->iconColor,
				'--crfab-label-bg' => $appearance->labelBackgroundColor,
				'--crfab-label-fg' => $appearance->labelColor,
				'--crfab-size' => $appearance->getButtonSize() . 'px',
				'--crfab-radius' => $appearance->getRadius(),
				'--crfab-label-radius' => $appearance->getLabelRadius(),
				...($shadow !== Shadow::None ? ['--crfab-shadow-color' => $appearance->shadowColor] : []),
				...($appearance->outlineWidth > 0 ? [
					'--crfab-outline-width' => $appearance->outlineWidth . 'px',
					'--crfab-outline-color' => $appearance->outlineColor,
				] : []),
				'--crfab-x' => $appearance->offsetX . 'px',
				'--crfab-y' => $appearance->offsetY . 'px',
				...($mobile ? [
					'--crfab-mx' => $appearance->mobileOffsetX . 'px',
					'--crfab-my' => $appearance->mobileOffsetY . 'px',
				] : []),
				'--crfab-z' => (string)$appearance->zIndex,
				// One that was registered is the keyframes it names
				...($animation !== null && $animation->isRegistered() ? ['--crfab-anim-name' => $animation->keyframes] : []),
				...($designed ? [
					'--crfab-anim-duration' => round($appearance->animationDuration * 1_000) . 'ms',
					'--crfab-anim-strength' => (string)round($appearance->animationStrength / 100, 2),
				] : []),
			],
			'data' => [
				'crfab' => $key,
				'crfab-config' => $this->getClientConfig($group) ?: null,
			],
			// Groups that wait for something start out hidden, and the script shows them once it's time
			'hidden' => $rules->isDeferred(),
		];
	}

	/**
	 * @param Appearance|null $appearance The appearance of the button's group, whose labels show on hover without one
	 * @return array<string, mixed>
	 */
	public function getButtonAttributes(Button $button, ?Appearance $appearance = null): array
	{
		$url = $button->getUrl();
		$labelMode = $button->getLabelMode() ?? $appearance?->getLabelMode() ?? LabelMode::Hover;

		$attributes = [
			'class' => ['crfab-button', 'crfab-button--label-' . $labelMode->value],
			'data' => [
				'crfab-type' => $button->type,
			],
			'style' => array_filter([
				'--crfab-bg' => $button->backgroundColor,
				'--crfab-fg' => $button->iconColor,
				'--crfab-outline-color' => $button->outlineColor,
			]),
		];

		if ($url !== null) {
			$attributes['href'] = $url;
		} else {
			$attributes['type'] = 'button';
		}

		// The action's own attributes last, so it can add to the ones above or take them over
		foreach ($button->getAction()?->attributes($button) ?? [] as $name => $value) {
			if (str_starts_with($name, 'data-')) {
				$attributes['data'][substr($name, 5)] = $value;
			} elseif ($name === 'class') {
				$attributes['class'] = [...$attributes['class'], ...(array)$value];
			} else {
				$attributes[$name] = $value;
			}
		}

		return $attributes;
	}

	/**
	 * @return string What the group's skip link says: “Skip to:” and the group's name on its site, in the site's
	 *   language. The name goes through the site's translations too, and a group without one goes by its label.
	 */
	public function getSkipLinkText(Group $group): string
	{
		$name = trim((string)$group->title);
		$label = $name !== '' ? Craft::t('site', $name) : $this->getGroupLabel($group);

		return Craft::t(Plugin::HANDLE, 'Skip to: {label}', ['label' => $label]);
	}

	/**
	 * @return string What the group is called on the page: its label, which a menu's main button shows, or a generic
	 *   name
	 */
	private function getGroupLabel(Group $group): string
	{
		$label = trim($group->getAppearance()->triggerLabel);

		return $label !== '' ? $label : Craft::t(Plugin::HANDLE, 'Quick actions');
	}
}
