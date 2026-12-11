<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Models;

use ContentReactor\FabMenu\Enums\Layout;
use ContentReactor\FabMenu\Plugin;
use Craft;
use craft\base\Model;
use craft\helpers\UrlHelper;
use craft\models\Site;
use DateTime;

/**
 * A group of floating buttons: one widget on the page, with its buttons, its looks and the rules for showing it.
 */
class Group extends Model
{
	public ?int $id = null;
	public ?string $uid = null;
	public string $name = '';
	public bool $enabled = true;

	/** The site the group is shown on, or `null` for every site */
	public ?int $siteId = null;
	public ?int $sortOrder = null;
	public ?DateTime $dateCreated = null;
	public ?DateTime $dateUpdated = null;

	private ?Appearance $_appearance = null;
	private ?Rules $_rules = null;

	/** @var Button[] */
	private array $_buttons = [];

	public function getAppearance(): Appearance
	{
		return $this->_appearance ??= new Appearance();
	}

	/**
	 * @param Appearance|array<string, mixed> $appearance
	 */
	public function setAppearance(Appearance|array $appearance): void
	{
		$this->_appearance = $appearance instanceof Appearance ? $appearance : new Appearance(self::known(Appearance::class, $appearance));
	}

	public function getRules(): Rules
	{
		return $this->_rules ??= new Rules();
	}

	/**
	 * @param Rules|array<string, mixed> $rules
	 */
	public function setRules(Rules|array $rules): void
	{
		$this->_rules = $rules instanceof Rules ? $rules : new Rules(self::known(Rules::class, $rules));
	}

	/**
	 * @return Button[] Every button of the group, in order
	 */
	public function getButtons(): array
	{
		return $this->_buttons;
	}

	/**
	 * @param array<Button|array<string, mixed>> $buttons
	 */
	public function setButtons(array $buttons): void
	{
		$this->_buttons = [];

		foreach ($buttons as $button) {
			$button = $button instanceof Button ? $button : new Button(self::known(Button::class, $button));
			$button->groupId = $this->id;
			$this->_buttons[] = $button;
		}
	}

	/**
	 * @return Button[] The buttons that are shown on the front end
	 */
	public function getRenderableButtons(): array
	{
		return array_values(array_filter($this->_buttons, static fn(Button $button): bool => $button->isRenderable()));
	}

	/**
	 * @return bool Whether the buttons sit behind a main button. A menu of one would only hide its button, so it
	 *   takes more than one.
	 */
	public function isMenu(): bool
	{
		return $this->getAppearance()->getLayout() === Layout::Menu && count($this->getRenderableButtons()) > 1;
	}

	public function getSite(): ?Site
	{
		return $this->siteId !== null ? Craft::$app->getSites()->getSiteById($this->siteId) : null;
	}

	public function getCpEditUrl(): ?string
	{
		return $this->id !== null ? UrlHelper::cpUrl(Plugin::HANDLE . '/groups/' . $this->id) : null;
	}

	/**
	 * Leaves out what a model has no property for, e.g. a setting stored by a newer version of the plugin,
	 * which would otherwise stop the group from loading at all.
	 *
	 * @param class-string $class
	 * @param array<string, mixed> $values
	 * @return array<string, mixed>
	 */
	private static function known(string $class, array $values): array
	{
		return array_intersect_key($values, get_class_vars($class));
	}

	/**
	 * @return array<mixed>
	 */
	protected function defineRules(): array
	{
		return [
			[['name'], 'trim'],
			[['name'], 'required'],
			[['name'], 'string', 'max' => 255],
			[['enabled'], 'boolean'],
			[['siteId'], 'validateSite'],
		];
	}

	public function validateSite(string $attribute): void
	{
		if ($this->siteId !== null && $this->getSite() === null) {
			$this->addError($attribute, Craft::t(Plugin::HANDLE, 'That site doesn’t exist.'));
		}
	}

	/**
	 * The group is only as valid as what it's made of. The parts keep their own errors, for their own fields,
	 * and the group gets one of its own for each part that has any.
	 */
	public function afterValidate(): void
	{
		if (!$this->getAppearance()->validate()) {
			$this->addError('appearance', Craft::t(Plugin::HANDLE, 'The appearance settings have errors.'));
		}

		if (!$this->getRules()->validate()) {
			$this->addError('rules', Craft::t(Plugin::HANDLE, 'The visibility settings have errors.'));
		}

		foreach ($this->_buttons as $button) {
			if (!$button->validate()) {
				$this->addError('buttons', Craft::t(Plugin::HANDLE, 'Some buttons have errors.'));

				break;
			}
		}

		parent::afterValidate();
	}

	/**
	 * @return array<string, string>
	 */
	public function attributeLabels(): array
	{
		return [
			'name' => Craft::t(Plugin::HANDLE, 'Name'),
			'enabled' => Craft::t(Plugin::HANDLE, 'Enabled'),
			'siteId' => Craft::t(Plugin::HANDLE, 'Site'),
		];
	}
}
