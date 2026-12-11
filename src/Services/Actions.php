<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Services;

use ContentReactor\FabMenu\Actions\{
	ActionInterface,
	BackToTop,
	Copy,
	Email,
	Messenger,
	Phone,
	PrintPage,
	Share,
	Sms,
	Telegram,
	Url,
	WhatsApp,
};
use ContentReactor\FabMenu\Events\RegisterActionsEvent;
use yii\base\{
	Component,
	InvalidConfigException,
};

/**
 * Collects what buttons can do.
 *
 * Listen for {@see self::EVENT_REGISTER_ACTIONS} to add your own action, or to drop a built-in one:
 *
 * ```php
 * use ContentReactor\FabMenu\Events\RegisterActionsEvent;
 * use ContentReactor\FabMenu\Services\Actions;
 * use yii\base\Event;
 *
 * Event::on(Actions::class, Actions::EVENT_REGISTER_ACTIONS, function(RegisterActionsEvent $event): void {
 *     $event->actions[] = Directions::class;
 *     unset($event->actions['print']);
 * });
 * ```
 */
class Actions extends Component
{
	public const EVENT_REGISTER_ACTIONS = 'registerActions';

	/**
	 * @var array<string, ActionInterface>|null
	 */
	private ?array $actions = null;

	/**
	 * @return array<string, ActionInterface> Every registered action, by handle
	 */
	public function getAllActions(): array
	{
		if ($this->actions !== null) {
			return $this->actions;
		}

		$event = new RegisterActionsEvent(['actions' => $this->defaultActions()]);
		$this->trigger(self::EVENT_REGISTER_ACTIONS, $event);

		$this->actions = [];

		foreach ($event->actions as $action) {
			if (is_string($action)) {
				$action = new $action();
			}

			if (!$action instanceof ActionInterface) {
				throw new InvalidConfigException(sprintf('Button actions have to implement %s.', ActionInterface::class));
			}

			$this->actions[$action->handle()] = $action;
		}

		return $this->actions;
	}

	public function getAction(string $handle): ?ActionInterface
	{
		return $this->getAllActions()[$handle] ?? null;
	}

	/**
	 * @return array<string, array<string, ActionInterface>> The actions by their category, as a select lists them
	 */
	public function getActionsByCategory(): array
	{
		$categories = [];

		foreach ($this->getAllActions() as $handle => $action) {
			$categories[$action->category()][$handle] = $action;
		}

		return $categories;
	}

	/**
	 * The actions that ship with the plugin.
	 *
	 * @return array<string, class-string<ActionInterface>>
	 */
	protected function defaultActions(): array
	{
		return [
			'url' => Url::class,
			'phone' => Phone::class,
			'email' => Email::class,
			'sms' => Sms::class,
			'whatsapp' => WhatsApp::class,
			'telegram' => Telegram::class,
			'messenger' => Messenger::class,
			'backToTop' => BackToTop::class,
			'share' => Share::class,
			'copy' => Copy::class,
			'print' => PrintPage::class,
		];
	}
}
