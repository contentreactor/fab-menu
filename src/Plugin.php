<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu;

use ContentReactor\FabMenu\Elements\Group;
use ContentReactor\FabMenu\Jobs\ApplySiteChanges;
use ContentReactor\FabMenu\Models\Settings;
use ContentReactor\FabMenu\Services\{
	Actions,
	Animations,
	Frontend,
	Groups,
	Icons,
	Visibility,
};
use ContentReactor\FabMenu\Web\Twig\Variable;
use Craft;
use craft\base\{
	Model,
	Plugin as BasePlugin,
};
use craft\events\{
	RegisterComponentTypesEvent,
	RegisterUrlRulesEvent,
};
use craft\helpers\Queue;
use craft\services\{
	Elements,
	Sites,
};
use craft\web\{
	UrlManager,
	View,
};
use craft\web\twig\variables\CraftVariable;
use yii\base\Event;

/**
 * FAB Menu: floating action buttons for the front end, managed in the control panel.
 *
 * It comes in two editions, as the Plugin Store sells them. Lite is free and comes first, so it's the edition the
 * plugin installs with: one group, with as many buttons as it needs. Pro has as many groups as a site needs.
 *
 * @method static Plugin getInstance()
 * @method Settings getSettings()
 * @property-read Actions $actions
 * @property-read Frontend $frontend
 * @property-read Groups $groups
 * @property-read Icons $icons
 * @property-read Visibility $visibility
 * @author ContentReactor <support@contentreactor.com>
 * @copyright ContentReactor
 * @license https://craftcms.github.io/license/ Craft License
 */
class Plugin extends BasePlugin
{
	public const HANDLE = 'fab-menu';

	public const EDITION_LITE = 'lite';

	public const EDITION_PRO = 'pro';

	/**
	 * @var int How many groups the Lite edition works with
	 */
	public const LITE_GROUPS = 1;

	/**
	 * @var string The permission Craft adds for the plugin's control panel section, which everything in it asks for
	 */
	public const PERMISSION_ACCESS = 'accessPlugin-' . self::HANDLE;

	public string $schemaVersion = '1.2.0';
	public bool $hasCpSettings = true;
	public bool $hasCpSection = true;

	/**
	 * @return array<string, mixed>
	 */
	public static function config(): array
	{
		return [
			'components' => [
				'actions' => Actions::class,
				'animations' => Animations::class,
				'frontend' => Frontend::class,
				'groups' => Groups::class,
				'icons' => Icons::class,
				'visibility' => Visibility::class,
			],
		];
	}

	/**
	 * @return string[]
	 */
	public static function editions(): array
	{
		return [
			self::EDITION_LITE,
			self::EDITION_PRO,
		];
	}

	public function init(): void
	{
		if (!Craft::$app->getRequest()->getIsConsoleRequest()) {
			$this->controllerNamespace = __NAMESPACE__ . '\\Controllers';
		}

		parent::init();

		$this->registerElementType();
		$this->registerSiteChanges();
		$this->registerCpUrlRules();
		$this->registerVariable();
		$this->registerFrontend();
	}

	public function isPro(): bool
	{
		return $this->is(self::EDITION_PRO);
	}

	/**
	 * @return string What the Lite edition says where it stops: at the group it comes with
	 */
	public static function liteMessage(): string
	{
		return Craft::t(self::HANDLE, 'FAB Menu Lite comes with one group. FAB Menu Pro has as many as you need.');
	}

	public function getActions(): Actions
	{
		return $this->get('actions');
	}

	public function getAnimations(): Animations
	{
		return $this->get('animations');
	}

	public function getFrontend(): Frontend
	{
		return $this->get('frontend');
	}

	public function getGroups(): Groups
	{
		return $this->get('groups');
	}

	public function getIcons(): Icons
	{
		return $this->get('icons');
	}

	public function getVisibility(): Visibility
	{
		return $this->get('visibility');
	}

	protected function createSettingsModel(): ?Model
	{
		return new Settings();
	}

	protected function settingsHtml(): ?string
	{
		return Craft::$app->getView()->renderTemplate(self::HANDLE . '/_settings.twig', [
			'plugin' => $this,
			'settings' => $this->getSettings(),
			// What a project's config file sets can't be changed on the screen, as the file wins either way
			'overrides' => array_keys(Craft::$app->getConfig()->getConfigFromFile(self::HANDLE)),
		], View::TEMPLATE_MODE_CP);
	}

	private function registerElementType(): void
	{
		Event::on(
			Elements::class,
			Elements::EVENT_REGISTER_ELEMENT_TYPES,
			static function(RegisterComponentTypesEvent $event): void {
				$event->types[] = Group::class;
			},
		);
	}

	/**
	 * Has the groups follow the sites: a site that's added, joins a site group or takes a language a group is on gets
	 * the group, and one that leaves loses it. Craft says so wherever the project config is applied.
	 */
	private function registerSiteChanges(): void
	{
		$apply = static function(): void {
			Queue::push(new ApplySiteChanges());
		};

		Event::on(Sites::class, Sites::EVENT_AFTER_SAVE_SITE, $apply);
		Event::on(Sites::class, Sites::EVENT_AFTER_DELETE_SITE, $apply);
	}

	private function registerCpUrlRules(): void
	{
		Event::on(
			UrlManager::class,
			UrlManager::EVENT_REGISTER_CP_URL_RULES,
			static function(RegisterUrlRulesEvent $event): void {
				$event->rules = [...$event->rules, ...require __DIR__ . '/Config/CpRoutes.php'];
			},
		);
	}

	/**
	 * Makes the plugin available to templates as `craft.fabMenu`.
	 */
	private function registerVariable(): void
	{
		Event::on(
			CraftVariable::class,
			CraftVariable::EVENT_INIT,
			static function(Event $event): void {
				/** @var CraftVariable $variable */
				$variable = $event->sender;
				$variable->set('fabMenu', Variable::class);
			},
		);
	}

	/**
	 * Adds the groups to front end pages, right before `</body>`.
	 *
	 * The listeners are bound whatever the request, and decide for themselves once a page is rendered: which
	 * kind of request this is can change after the plugin has loaded, e.g. in tests.
	 */
	private function registerFrontend(): void
	{
		Event::on(View::class, View::EVENT_BEGIN_PAGE, fn() => $this->getFrontend()->reset());
		Event::on(View::class, View::EVENT_END_BODY, fn() => $this->getFrontend()->inject());
	}
}
