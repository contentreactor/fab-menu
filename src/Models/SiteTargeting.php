<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Models;

use ContentReactor\FabMenu\Plugin;
use Craft;
use craft\base\Model;
use craft\helpers\StringHelper;
use craft\models\Site;

/**
 * Which sites a group is on: every one of them, or the ones picked by site group, by language and one by one, which
 * add up. Stored with the group as JSON.
 *
 * Site groups and sites are kept by their UIDs, which are the same in every environment, and the picks are resolved
 * whenever they're needed: a site that joins a site group, or takes a language the group is on, gets the group too.
 */
class SiteTargeting extends Model
{
	/** Whether the group is on every site, whatever else is picked */
	public bool $allSites = true;

	/** @var string[] The UIDs of the site groups whose sites the group is on */
	public array $siteGroups = [];

	/** @var string[] The languages whose sites the group is on, e.g. `de-AT` */
	public array $languages = [];

	/** @var string[] The UIDs of sites the group is on */
	public array $sites = [];

	/**
	 * @return int[] The IDs of the sites the picks add up to, in the order Craft has them. Disabled sites count, as
	 *   they're where a site is put together before it goes live.
	 */
	public function getSiteIds(): array
	{
		return array_values(array_map(
			static fn(Site $site): int => (int)$site->id,
			array_filter(Craft::$app->getSites()->getAllSites(true), $this->includesSite(...)),
		));
	}

	public function includesSite(Site $site): bool
	{
		if ($this->allSites || in_array($site->uid, $this->sites, true) || in_array($site->language, $this->languages, true)) {
			return true;
		}

		foreach (Craft::$app->getSites()->getAllGroups() as $group) {
			if ($group->id === $site->groupId && in_array($group->uid, $this->siteGroups, true)) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @return bool Whether the group is on a site. Every site, even one Craft doesn't know, for a group on all of them.
	 */
	public function includesSiteId(int $siteId): bool
	{
		if ($this->allSites) {
			return true;
		}

		$site = Craft::$app->getSites()->getSiteById($siteId, true);

		return $site !== null && $this->includesSite($site);
	}

	/**
	 * Goes back to what the group picked before, wherever a change reaches a site the user may not edit: a site group,
	 * a language or a site is theirs to tick or untick only if they may edit all the sites it stands for, and so is the
	 * switch for all sites.
	 *
	 * @param self $before What the group picked before
	 * @param int[] $editableSiteIds The IDs of the sites the user may edit
	 */
	public function keepUneditable(self $before, array $editableSiteIds): void
	{
		if (!self::isEditable('allSites', true, $editableSiteIds)) {
			$this->allSites = $before->allSites;
		}

		foreach (['siteGroups', 'languages', 'sites'] as $list) {
			$isEditable = static fn(string $pick): bool => self::isEditable($list, [$pick], $editableSiteIds);

			$this->$list = array_values(array_unique([
				...array_filter($before->$list, static fn(string $pick): bool => !$isEditable($pick)),
				...array_filter($this->$list, $isEditable),
			]));
		}
	}

	/**
	 * @param string $attribute The attribute a pick is in, e.g. `languages`
	 * @param string[]|bool $value The pick, as the attribute has it
	 * @param int[] $editableSiteIds The IDs of the sites the user may edit
	 * @return bool Whether the user may edit all the sites a pick stands for. One that stands for none any more is
	 *   theirs to clean up.
	 */
	public static function isEditable(string $attribute, array|bool $value, array $editableSiteIds): bool
	{
		$pick = new self(['allSites' => false]);
		$pick->$attribute = $value;

		return array_diff($pick->getSiteIds(), $editableSiteIds) === [];
	}

	/**
	 * @return string What the picks are, for a list: “All sites”, or the names of the site groups, languages and sites
	 *   picked, in that order
	 */
	public function describe(): string
	{
		if ($this->allSites) {
			return Craft::t(Plugin::HANDLE, 'All sites');
		}

		$sites = Craft::$app->getSites();
		$names = [];

		foreach ($this->siteGroups as $uid) {
			$group = $sites->getGroupByUid($uid);

			if ($group !== null) {
				$names[] = Craft::t('site', $group->getName());
			}
		}

		foreach ($this->languages as $language) {
			$names[] = self::languageName($language);
		}

		foreach ($sites->getAllSites(true) as $site) {
			if (in_array($site->uid, $this->sites, true)) {
				$names[] = $site->getUiLabel();
			}
		}

		return $names !== [] ? implode(', ', $names) : Craft::t(Plugin::HANDLE, 'No sites');
	}

	/**
	 * @return array<string, string> The languages the sites are in, as the control panel's language names them, by
	 *   language ID
	 */
	public static function languageOptions(): array
	{
		$languages = [];

		foreach (Craft::$app->getSites()->getAllSites(true) as $site) {
			$languages[$site->language] ??= self::languageName($site->language);
		}

		asort($languages);

		return $languages;
	}

	public static function languageName(string $language): string
	{
		return Craft::$app->getI18n()->getLocaleById($language)->getDisplayName(Craft::$app->language);
	}

	/**
	 * Cleans up what the edit screen posts: a list nothing is ticked in arrives as a blank.
	 *
	 * @param array<string, mixed> $values
	 * @param bool $safeOnly
	 */
	public function setAttributes($values, $safeOnly = true): void
	{
		foreach (['siteGroups', 'languages', 'sites'] as $list) {
			if (array_key_exists($list, $values)) {
				$picked = is_array($values[$list]) ? $values[$list] : [];
				$values[$list] = array_values(array_unique(array_filter(
					$picked,
					static fn(mixed $value): bool => is_string($value) && $value !== '',
				)));
			}
		}

		parent::setAttributes($values, $safeOnly);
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
		$uid = ['match', 'pattern' => '/^' . StringHelper::UUID_PATTERN . '$/'];

		return [
			[['allSites'], 'boolean'],
			[['siteGroups', 'sites'], 'each', 'rule' => $uid],
			[['languages'], 'each', 'rule' => ['string', 'max' => 12]],
			// Checked when blank too, as blank is exactly what's wrong with it
			[['sites'], 'validateSites', 'skipOnEmpty' => false],
		];
	}

	public function validateSites(string $attribute): void
	{
		if ($this->allSites) {
			return;
		}

		if ($this->siteGroups === [] && $this->languages === [] && $this->sites === []) {
			$this->addError($attribute, Craft::t(Plugin::HANDLE, 'Pick at least one site group, language or site.'));
		} elseif ($this->getSiteIds() === []) {
			$this->addError($attribute, Craft::t(Plugin::HANDLE, 'None of the sites picked exist any more.'));
		}
	}

	/**
	 * @return array<string, string>
	 */
	public function attributeLabels(): array
	{
		return [
			'allSites' => Craft::t(Plugin::HANDLE, 'Sites'),
			'siteGroups' => Craft::t(Plugin::HANDLE, 'Site groups'),
			'languages' => Craft::t(Plugin::HANDLE, 'Languages'),
			'sites' => Craft::t(Plugin::HANDLE, 'Sites'),
		];
	}
}
