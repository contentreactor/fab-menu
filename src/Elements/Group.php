<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Elements;

use ContentReactor\FabMenu\Elements\Db\GroupQuery;
use ContentReactor\FabMenu\Enums\Layout;
use ContentReactor\FabMenu\Models\{
	Appearance,
	Button,
	Rules,
	SiteTargeting,
};
use ContentReactor\FabMenu\Plugin;
use Craft;
use craft\base\{
	Element,
	Field,
};
use craft\db\{
	Query,
	Table,
};
use craft\elements\User;
use craft\helpers\{
	ElementHelper,
	Json,
	UrlHelper,
};

/**
 * A group of floating buttons: one widget on the page, with its buttons, its looks and the rules for showing it.
 *
 * Groups are elements, so they are on the sites their {@see SiteTargeting} picks, with a status for each of them, and
 * what they say can differ by site. Two translation methods decide how far it differs, with Craft's own meaning:
 *
 * - The texts, {@see self::$textTranslationMethod}: the name, the group label, the buttons' labels and the options
 *   of their actions that are texts, like the message of a WhatsApp button.
 * - The values, {@see self::$valueTranslationMethod}: what the buttons call, write to or link to, e.g. by site group,
 *   for a phone number per country.
 *
 * Both are for each site unless told otherwise: a group saved in one site changes what it says there and nowhere else.
 *
 * Saving a group in one site copies its texts and values to the other sites that share their translation key, the
 * way Craft copies a field's value. Everything else is shared by all sites: the buttons themselves, their order,
 * actions, icons and colors, the looks and the rules.
 *
 * @property-read Button[] $buttons
 */
class Group extends Element
{
	/**
	 * @var string[] The translation methods a group's texts and values can have, as Craft names them
	 */
	public const TRANSLATION_METHODS = [
		Field::TRANSLATION_METHOD_NONE,
		Field::TRANSLATION_METHOD_SITE,
		Field::TRANSLATION_METHOD_SITE_GROUP,
		Field::TRANSLATION_METHOD_LANGUAGE,
	];

	/** How a new group's texts and values differ by site: they're its own on each */
	public const DEFAULT_TRANSLATION_METHOD = Field::TRANSLATION_METHOD_SITE;

	public ?int $sortOrder = null;

	/** How the texts differ by site */
	public string $textTranslationMethod = self::DEFAULT_TRANSLATION_METHOD;

	/** How the buttons' values differ by site */
	public string $valueTranslationMethod = self::DEFAULT_TRANSLATION_METHOD;

	private ?Appearance $_appearance = null;
	private ?Rules $_rules = null;
	private ?SiteTargeting $_siteTargeting = null;

	/** @var Button[]|null `null` until they're loaded */
	private ?array $_buttons = null;

	public static function displayName(): string
	{
		return Craft::t(Plugin::HANDLE, 'Group');
	}

	public static function lowerDisplayName(): string
	{
		return Craft::t(Plugin::HANDLE, 'group');
	}

	public static function pluralDisplayName(): string
	{
		return Craft::t(Plugin::HANDLE, 'Groups');
	}

	public static function pluralLowerDisplayName(): string
	{
		return Craft::t(Plugin::HANDLE, 'groups');
	}

	public static function hasTitles(): bool
	{
		return true;
	}

	public static function isLocalized(): bool
	{
		return true;
	}

	public static function hasStatuses(): bool
	{
		return true;
	}

	/**
	 * @return GroupQuery<array-key, static>
	 */
	public static function find(): GroupQuery
	{
		return new GroupQuery(static::class);
	}

	/**
	 * @return array<string, string> The translation methods, as Craft names them in a field's settings
	 */
	public static function translationMethodOptions(): array
	{
		return [
			Field::TRANSLATION_METHOD_NONE => Craft::t('app', 'Not translatable'),
			Field::TRANSLATION_METHOD_SITE => Craft::t('app', 'Translate for each site'),
			Field::TRANSLATION_METHOD_SITE_GROUP => Craft::t('app', 'Translate for each site group'),
			Field::TRANSLATION_METHOD_LANGUAGE => Craft::t('app', 'Translate for each language'),
		];
	}

	public function __clone()
	{
		parent::__clone();

		// A copy, for another site or for the edit screen, has parts of its own
		$this->_appearance = $this->_appearance !== null ? clone $this->_appearance : null;
		$this->_rules = $this->_rules !== null ? clone $this->_rules : null;
		$this->_siteTargeting = $this->_siteTargeting !== null ? clone $this->_siteTargeting : null;

		if ($this->_buttons !== null) {
			$this->_buttons = array_map(static fn(Button $button): Button => clone $button, $this->_buttons);
		}
	}

	public function getAppearance(): Appearance
	{
		return $this->_appearance ??= new Appearance();
	}

	/**
	 * @param Appearance|array<string, mixed>|string|null $appearance As an object, as values, or as stored
	 */
	public function setAppearance(Appearance|array|string|null $appearance): void
	{
		$this->_appearance = $appearance instanceof Appearance
			? $appearance
			: new Appearance(self::known(Appearance::class, self::decode($appearance)));
	}

	public function getRules(): Rules
	{
		return $this->_rules ??= new Rules();
	}

	/**
	 * @param Rules|array<string, mixed>|string|null $rules As an object, as values, or as stored
	 */
	public function setRules(Rules|array|string|null $rules): void
	{
		$this->_rules = $rules instanceof Rules ? $rules : new Rules(self::known(Rules::class, self::decode($rules)));
	}

	public function getSiteTargeting(): SiteTargeting
	{
		return $this->_siteTargeting ??= new SiteTargeting();
	}

	/**
	 * @param SiteTargeting|array<string, mixed>|string|null $siteTargeting As an object, as values, or as stored
	 */
	public function setSiteTargeting(SiteTargeting|array|string|null $siteTargeting): void
	{
		$this->_siteTargeting = $siteTargeting instanceof SiteTargeting
			? $siteTargeting
			: new SiteTargeting(self::known(SiteTargeting::class, self::decode($siteTargeting)));
	}

	/**
	 * @return Button[] Every button of the group, in order, with what they say on the group's site
	 */
	public function getButtons(): array
	{
		if ($this->_buttons === null) {
			$this->_buttons = [];

			if ($this->id !== null) {
				Plugin::getInstance()->getGroups()->populateButtons([$this]);
			}
		}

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
		return array_values(array_filter($this->getButtons(), static fn(Button $button): bool => $button->isRenderable()));
	}

	/**
	 * @return bool Whether the buttons sit behind a main button. A menu of one would only hide its button, so it
	 *   takes more than one.
	 */
	public function isMenu(): bool
	{
		return $this->getAppearance()->getLayout() === Layout::Menu && count($this->getRenderableButtons()) > 1;
	}

	/**
	 * @return int[] The sites the group is on. The primary site for one whose sites are all gone, which saving it
	 *   again settles.
	 */
	public function getSupportedSites(): array
	{
		return $this->getSiteTargeting()->getSiteIds() ?: [Craft::$app->getSites()->getPrimarySite()->id];
	}

	/**
	 * @return int[] The IDs of the sites the group is stored on, which are still the ones it was on for a group whose
	 *   picks no site matches any more. None for a group that isn't saved yet.
	 */
	public function getSavedSiteIds(): array
	{
		if ($this->id === null) {
			return [];
		}

		$siteIds = (new Query())
			->select(['siteId'])
			->from(Table::ELEMENTS_SITES)
			->where(['elementId' => $this->id])
			->column();

		// Craft keeps a deleted site's rows until garbage collection
		return array_values(array_intersect(Craft::$app->getSites()->getAllSiteIds(true), array_map('intval', $siteIds)));
	}

	/**
	 * @return bool Whether the group is shown on the front end of its site: it's enabled, and enabled for the site
	 */
	public function isLive(): bool
	{
		return $this->getStatus() === self::STATUS_ENABLED;
	}

	public function getIsTitleTranslatable(): bool
	{
		return $this->textTranslationMethod !== Field::TRANSLATION_METHOD_NONE;
	}

	public function getTitleTranslationDescription(): ?string
	{
		return ElementHelper::translationDescription($this->textTranslationMethod);
	}

	/**
	 * @return string A key of the site's own, so Craft never copies the title to another site itself. It would go by
	 *   the translation method the other site's group was loaded with, before the save brings the one it was saved
	 *   with: {@see self::propagateFrom()} copies the title along with the other texts instead.
	 */
	public function getTitleTranslationKey(): string
	{
		return ElementHelper::translationKey($this, Field::TRANSLATION_METHOD_SITE);
	}

	/**
	 * @return string What the sites that share the group's texts have in common, see {@see ElementHelper::translationKey()}
	 */
	public function getTextTranslationKey(): string
	{
		return ElementHelper::translationKey($this, $this->textTranslationMethod);
	}

	/**
	 * @return string What the sites that share the buttons' values have in common
	 */
	public function getValueTranslationKey(): string
	{
		return ElementHelper::translationKey($this, $this->valueTranslationMethod);
	}

	public function canView(User $user): bool
	{
		return $user->can(Plugin::PERMISSION_ACCESS);
	}

	public function canSave(User $user): bool
	{
		return $user->can(Plugin::PERMISSION_ACCESS);
	}

	/**
	 * A group is deleted from all of its sites at once, so it takes permission to edit each of them.
	 */
	public function canDelete(User $user): bool
	{
		if (!$user->can(Plugin::PERMISSION_ACCESS)) {
			return false;
		}

		if (!Craft::$app->getIsMultiSite()) {
			return true;
		}

		foreach ($this->getSavedSiteIds() as $siteId) {
			if (!$user->can('editSite:' . Craft::$app->getSites()->getSiteById($siteId, true)?->uid)) {
				return false;
			}
		}

		return true;
	}

	public function canDuplicate(User $user): bool
	{
		return false;
	}

	protected function cpEditUrl(): ?string
	{
		return Plugin::HANDLE . '/groups/' . $this->id;
	}

	public function getPostEditUrl(): ?string
	{
		return UrlHelper::cpUrl(Plugin::HANDLE);
	}

	/**
	 * @return array<mixed>
	 */
	protected function defineRules(): array
	{
		return [
			...parent::defineRules(),
			[['textTranslationMethod', 'valueTranslationMethod'], 'in', 'range' => self::TRANSLATION_METHODS],
		];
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

		if (!$this->getSiteTargeting()->validate()) {
			$this->addError('siteTargeting', Craft::t(Plugin::HANDLE, 'The site settings have errors.'));
		} elseif ($this->id !== null && !in_array($this->siteId, $this->getSupportedSites(), true)) {
			// What the group says on this site would have nowhere to go
			$this->getSiteTargeting()->addError('sites', Craft::t(Plugin::HANDLE, 'The group stays on {site} while it’s edited there. To take it off, edit it on one of the sites it stays on.', [
				'site' => $this->getSite()->getUiLabel(),
			]));
			$this->addError('siteTargeting', Craft::t(Plugin::HANDLE, 'The site settings have errors.'));
		}

		foreach ($this->getButtons() as $button) {
			if (!$button->validate()) {
				$this->addError('buttons', Craft::t(Plugin::HANDLE, 'Some buttons have errors.'));

				break;
			}
		}

		parent::afterValidate();
	}

	/**
	 * A group saved in another site brings along what all sites share, and what this one shares with it.
	 */
	public function beforeSave(bool $isNew): bool
	{
		if ($this->propagating && $this->propagatingFrom instanceof self) {
			$this->propagateFrom($this->propagatingFrom);
		}

		return parent::beforeSave($isNew);
	}

	/**
	 * Stores the group: what all sites share once, when it's saved in its first site, and what it says for each site
	 * it is saved in, that one and the ones it's propagated to.
	 */
	public function afterSave(bool $isNew): void
	{
		$groups = Plugin::getInstance()->getGroups();

		if (!$this->propagating) {
			$groups->saveSharedData($this, $isNew);
		}

		$groups->saveSiteData($this);

		parent::afterSave($isNew);
	}

	/**
	 * @return array<string, string>
	 */
	public function attributeLabels(): array
	{
		return [
			...parent::attributeLabels(),
			'title' => Craft::t(Plugin::HANDLE, 'Name'),
			'enabled' => Craft::t(Plugin::HANDLE, 'Enabled'),
			'textTranslationMethod' => Craft::t(Plugin::HANDLE, 'Texts'),
			'valueTranslationMethod' => Craft::t(Plugin::HANDLE, 'Values'),
		];
	}

	/**
	 * Takes on what the group is like in the site it was saved in. The buttons come along, with this site's own label,
	 * value and text options where the translation keys say this site has its own. A button the site hasn't had yet
	 * starts out with everything the other site has.
	 *
	 * A site the group is new to has nothing of its own yet. It starts out with what the group says on a site it shares
	 * that with, if there is one, rather than on the one it was saved in: the next save here would bring it to all the
	 * sites that share it, over what they say.
	 */
	private function propagateFrom(self $from): void
	{
		$this->sortOrder = $from->sortOrder;
		$this->textTranslationMethod = $from->textTranslationMethod;
		$this->valueTranslationMethod = $from->valueTranslationMethod;
		$this->setSiteTargeting(clone $from->getSiteTargeting());
		$this->setRules(clone $from->getRules());

		$texts = $this->sourceOf($this->textTranslationMethod, $from);
		$values = $this->sourceOf($this->valueTranslationMethod, $from);

		$appearance = clone $from->getAppearance();
		$appearance->triggerLabel = $texts->getAppearance()->triggerLabel;

		$this->title = $texts->title;
		$this->setAppearance($appearance);

		$ownTexts = $texts !== $from ? $texts->buttonsOnSite() : [];
		$ownValues = $values !== $from ? $values->buttonsOnSite() : [];
		$buttons = [];

		foreach ($from->getButtons() as $source) {
			$button = clone $source;

			if (isset($ownTexts[$source->id])) {
				$own = $ownTexts[$source->id];
				$button->label = $own->label;

				foreach ($button->getTextOptionNames() as $name) {
					if (array_key_exists($name, $own->options)) {
						$button->options[$name] = $own->options[$name];
					} else {
						unset($button->options[$name]);
					}
				}
			}

			if (isset($ownValues[$source->id])) {
				$button->value = $ownValues[$source->id]->value;
			}

			$buttons[] = $button;
		}

		$this->setButtons($buttons);
	}

	/**
	 * @param string $method The translation method of what is asked for, the texts or the values
	 * @param self $from The group on the site it was saved in
	 * @return self The group on the site this one has its texts or values from: the one it was saved in, this one, or
	 *   for a site the group is new to, another one that shares them
	 */
	private function sourceOf(string $method, self $from): self
	{
		$key = ElementHelper::translationKey($this, $method);

		if ($from->propagateAll || $key === ElementHelper::translationKey($from, $method)) {
			return $from;
		}

		if (!$this->isNewForSite) {
			return $this;
		}

		// Only sites the group stays on: what it said on the ones it leaves is gone by now
		$siteIds = array_filter(
			$from->getSupportedSites(),
			fn(int $siteId): bool => $siteId !== $this->siteId
				&& ElementHelper::translationKey(new self(['siteId' => $siteId]), $method) === $key,
		);

		if ($siteIds === []) {
			return $from;
		}

		$groups = self::find()->id($this->id)->siteId($siteIds)->status(null)->indexBy('siteId')->all();

		foreach ($siteIds as $siteId) {
			if (isset($groups[$siteId])) {
				return $groups[$siteId];
			}
		}

		return $from;
	}

	/**
	 * @return array<int, Button> The buttons that say something on the group's site already, by their IDs
	 */
	private function buttonsOnSite(): array
	{
		$buttons = [];

		foreach ($this->getButtons() as $button) {
			if ($button->id !== null && $button->siteId !== null) {
				$buttons[$button->id] = $button;
			}
		}

		return $buttons;
	}

	/**
	 * @param array<string, mixed>|string|null $values As values, or as the JSON they're stored as
	 * @return array<string, mixed>
	 */
	private static function decode(array|string|null $values): array
	{
		if (is_array($values)) {
			return $values;
		}

		$decoded = $values !== null && $values !== '' ? Json::decodeIfJson($values) : [];

		return is_array($decoded) ? $decoded : [];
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
}
