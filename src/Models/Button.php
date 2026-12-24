<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Models;

use ContentReactor\FabMenu\Actions\{
	Action,
	ActionInterface,
};
use ContentReactor\FabMenu\Enums\LabelMode;
use ContentReactor\FabMenu\Helpers\Color;
use ContentReactor\FabMenu\Plugin;
use Craft;
use craft\base\Model;
use craft\validators\ColorValidator;

/**
 * One button of a group: what it does, what it says and how it looks.
 *
 * Its label, its value and the options of its action are what it says and does on one site, the one its group was
 * loaded for. The rest is the same on every site.
 */
class Button extends Model
{
	public ?int $id = null;
	public ?string $uid = null;
	public ?int $groupId = null;
	public bool $enabled = true;

	/** The handle of the button's action, e.g. `phone` */
	public string $type = 'url';

	/** What the action works with: a URL, a phone number, an email address */
	public string $value = '';
	public string $label = '';

	/** The handle of the button's icon. Blank for the action's own. */
	public string $icon = '';

	/** Blank for the group's button color */
	public string $backgroundColor = '';

	/** Blank for the group's icon color */
	public string $iconColor = '';

	/** Blank for the group's outline color */
	public string $outlineColor = '';

	/** When the label shows, see {@see LabelMode}. Blank for when the group shows its labels. */
	public string $labelMode = '';

	/** @var array<string, mixed> The options of the button's action, by name */
	public array $options = [];
	public ?int $sortOrder = null;

	/**
	 * The site the label, the value and the options were stored for. `null` for a button that has none stored for its
	 * group's site yet, e.g. one that was just added.
	 */
	public ?int $siteId = null;

	/**
	 * @return LabelMode|null When the button's label shows, or `null` for when the group shows its labels
	 */
	public function getLabelMode(): ?LabelMode
	{
		return LabelMode::tryFrom($this->labelMode);
	}

	/**
	 * @return ActionInterface|null The button's action, or `null` when nothing registers it any more
	 */
	public function getAction(): ?ActionInterface
	{
		return Plugin::getInstance()->getActions()->getAction($this->type);
	}

	/**
	 * @return mixed An option of the button's action, or its default when the button doesn't set it
	 */
	public function getOption(string $name): mixed
	{
		if (array_key_exists($name, $this->options)) {
			return $this->options[$name];
		}

		foreach ($this->getAction()?->optionFields() ?? [] as $field) {
			if ($field['name'] === $name) {
				return $field['default'] ?? null;
			}
		}

		return null;
	}

	/**
	 * @return string[] The names of the options of the button's action that are texts, which are translated along
	 *   with the label: the ones whose field says it's `translatable`, and by default those of text fields
	 */
	public function getTextOptionNames(): array
	{
		$names = [];

		foreach ($this->getAction()?->optionFields() ?? [] as $field) {
			if ($field['translatable'] ?? in_array($field['type'], ['text', 'textarea'], true)) {
				$names[] = $field['name'];
			}
		}

		return $names;
	}

	/**
	 * @return string|null What the button links to, or `null` for buttons the front end script acts on
	 */
	public function getUrl(): ?string
	{
		return $this->getAction()?->url($this);
	}

	/**
	 * @return string The handle of the icon the button is drawn with
	 */
	public function getIconHandle(): string
	{
		$icons = Plugin::getInstance()->getIcons();

		if ($this->icon !== '' && $icons->hasIcon($this->icon)) {
			return $this->icon;
		}

		return $this->getAction()?->icon() ?? 'link';
	}

	/**
	 * @return string The label, or the action's own for buttons without one, so they are never nameless
	 */
	public function getDisplayLabel(): string
	{
		return $this->label !== '' ? $this->label : $this->getDefaultLabel();
	}

	/**
	 * @return string What the button says when its label is blank: what its action does, e.g. “Send an email”. The
	 *   name of an action that doesn't say, which is one that only implements {@see ActionInterface}.
	 */
	public function getDefaultLabel(): string
	{
		$action = $this->getAction();

		return $action instanceof Action ? $action->defaultLabel() : ($action?->name() ?? '');
	}

	/**
	 * @return bool Whether the button can be shown: it's enabled, its action exists, and it has something to do
	 */
	public function isRenderable(): bool
	{
		$action = $this->getAction();

		if (!$this->enabled || $action === null) {
			return false;
		}

		// Links need somewhere to go, which a blank value or an unresolved reference tag leaves them without
		return $action->url($this) !== null || isset($action->attributes($this)['data-crfab-action']);
	}

	/**
	 * Assigns what the edit screen posts for the button. Options arrive under the handle of the action they
	 * belong to, and only the ones of the button's own action are kept: a button that was just given another
	 * action comes with the options of the one it had, and starts out with the defaults of the new one.
	 *
	 * @param array<string, mixed> $values
	 */
	public function populate(array $values): void
	{
		$options = $values['options'] ?? [];
		unset($values['options'], $values['id'], $values['uid'], $values['groupId'], $values['sortOrder'], $values['siteId']);

		foreach (['type', 'value', 'label', 'icon', 'backgroundColor', 'iconColor', 'outlineColor', 'labelMode'] as $name) {
			if (isset($values[$name]) && !is_scalar($values[$name])) {
				unset($values[$name]);
			}
		}

		// The control panel's color fields post `1d4ed8` for `#1d4ed8`
		foreach (['backgroundColor', 'iconColor', 'outlineColor'] as $color) {
			if (isset($values[$color])) {
				$values[$color] = Color::normalize($values[$color]);
			}
		}

		$this->setAttributes($values);

		$posted = is_array($options) ? ($options[$this->type] ?? null) : null;
		$this->options = [];

		if (!is_array($posted)) {
			return;
		}

		foreach ($this->getAction()?->optionFields() ?? [] as $field) {
			$value = $posted[$field['name']] ?? null;

			$this->options[$field['name']] = match ($field['type']) {
				'lightswitch' => (bool)$value,
				default => is_scalar($value) ? trim((string)$value) : '',
			};
		}
	}

	/**
	 * @return array<string, mixed> What is stored in the button's settings column, which every site shares
	 */
	public function getSettings(): array
	{
		return [
			'backgroundColor' => $this->backgroundColor,
			'iconColor' => $this->iconColor,
			'outlineColor' => $this->outlineColor,
			'labelMode' => $this->labelMode,
		];
	}

	/**
	 * @return array<mixed>
	 */
	protected function defineRules(): array
	{
		return [
			[['value', 'label'], 'trim'],
			[['type'], 'required'],
			[['type'], 'validateType'],
			[['value'], 'string', 'max' => 2_000],
			[['label'], 'string', 'max' => 100],
			[['icon'], 'validateIcon'],
			[['backgroundColor', 'iconColor', 'outlineColor'], ColorValidator::class],
			[['labelMode'], 'in', 'range' => LabelMode::values()],
			[['enabled'], 'boolean'],
			// The action has the last word on the value and its own options
			[['value'], 'validateValue', 'skipOnEmpty' => false],
		];
	}

	public function validateType(string $attribute): void
	{
		if ($this->getAction() === null) {
			$this->addError($attribute, Craft::t(Plugin::HANDLE, '{value} is not an action.', [
				'value' => $this->type,
			]));
		}
	}

	public function validateIcon(string $attribute): void
	{
		if ($this->icon !== '' && !Plugin::getInstance()->getIcons()->hasIcon($this->icon)) {
			$this->addError($attribute, Craft::t(Plugin::HANDLE, '{value} is not an icon.', [
				'value' => $this->icon,
			]));
		}
	}

	public function validateValue(): void
	{
		$this->getAction()?->validate($this);
	}

	/**
	 * @return array<string, string>
	 */
	public function attributeLabels(): array
	{
		return [
			'type' => Craft::t(Plugin::HANDLE, 'Action'),
			'value' => Craft::t(Plugin::HANDLE, 'Value'),
			'label' => Craft::t(Plugin::HANDLE, 'Label'),
			'icon' => Craft::t(Plugin::HANDLE, 'Icon'),
			'backgroundColor' => Craft::t(Plugin::HANDLE, 'Button color'),
			'iconColor' => Craft::t(Plugin::HANDLE, 'Icon color'),
			'outlineColor' => Craft::t(Plugin::HANDLE, 'Outline color'),
			'labelMode' => Craft::t(Plugin::HANDLE, 'Show label'),
			'enabled' => Craft::t(Plugin::HANDLE, 'Enabled'),
		];
	}
}
