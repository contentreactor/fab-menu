<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Models;

use ContentReactor\FabMenu\Enums\{
	Audience,
	Device,
	UriMode,
};
use ContentReactor\FabMenu\Plugin;
use Craft;
use craft\base\Model;
use craft\helpers\{
	DateTimeHelper,
	StringHelper,
};
use DateTime;

/**
 * When and where a group is shown. Stored with the group, as JSON.
 *
 * The site, the audience with its user groups, the URI patterns and the date range are decided on the server, while
 * rendering the page.
 * The device, the weekly schedule, the delay and the scroll distance are left to the browser, so they keep working
 * on pages that come out of a static cache.
 */
class Rules extends Model
{
	/**
	 * @var string[] The rules that come with the Pro edition: the date range and the opening hours
	 */
	public const PRO_ATTRIBUTES = ['startDate', 'endDate', 'scheduled', 'days', 'timeFrom', 'timeTo'];

	public string $devices = 'all';
	public string $audience = 'everyone';

	/**
	 * @var string[] The UIDs of the user groups whose members the group is shown to, where the audience is logged-in
	 *   users. None for every logged-in user.
	 */
	public array $userGroups = [];
	public string $uriMode = 'all';

	/** @var string[] URI patterns, where `*` stands for anything and `/` for the homepage */
	public array $uris = [];

	/** Shown from this moment on */
	public ?DateTime $startDate = null;

	/** Shown until this moment */
	public ?DateTime $endDate = null;

	/** Whether the group is only shown on the days and between the times below */
	public bool $scheduled = false;

	/** @var int[] Days of the week the group is shown on, 1 for Monday to 7 for Sunday */
	public array $days = [1, 2, 3, 4, 5];

	/** Shown from this time of day, as `HH:MM` in the site's time zone */
	public string $timeFrom = '09:00';

	/** Shown until this time of day. Earlier than `timeFrom` for hours that run past midnight. */
	public string $timeTo = '17:00';

	/** Seconds the visitor is on the page before the group appears */
	public int $delay = 0;

	/** How far down the page the visitor scrolls before the group appears, as a percentage */
	public int $scrollPercent = 0;

	/** Whether the group goes away again when the visitor scrolls back above that point. Off for a group that stays once it has appeared. */
	public bool $hideOnScrollBack = true;

	public function getDevices(): Device
	{
		return Device::tryFrom($this->devices) ?? Device::All;
	}

	public function getAudience(): Audience
	{
		return Audience::tryFrom($this->audience) ?? Audience::Everyone;
	}

	public function getUriMode(): UriMode
	{
		return UriMode::tryFrom($this->uriMode) ?? UriMode::All;
	}

	/**
	 * @return bool Whether the group has dates or opening hours, the rules that come with the Pro edition
	 */
	public function hasProRules(): bool
	{
		return $this->startDate !== null || $this->endDate !== null || $this->scheduled;
	}

	/**
	 * The rules as the site goes by them, which is where the editions differ: FAB Menu Lite shows a group whatever
	 * its dates and opening hours are. They stay stored as they were, and count again on Pro.
	 */
	public function inForce(): static
	{
		if (!$this->hasProRules() || Plugin::getInstance()->isPro()) {
			return $this;
		}

		$rules = clone $this;
		$rules->startDate = null;
		$rules->endDate = null;
		$rules->scheduled = false;

		return $rules;
	}

	/**
	 * @return bool Whether the browser has anything to wait for before showing the group
	 */
	public function isDeferred(): bool
	{
		return $this->scheduled || $this->delay > 0 || $this->scrollPercent > 0;
	}

	/**
	 * Cleans up what the edit screen posts before it's assigned: patterns arrive as lines of text, days as strings,
	 * and a list nothing is ticked in as a blank.
	 *
	 * @param array<string, mixed> $values
	 * @param bool $safeOnly
	 */
	public function setAttributes($values, $safeOnly = true): void
	{
		if (array_key_exists('uris', $values)) {
			$values['uris'] = self::normalizeUris($values['uris']);
		}

		if (array_key_exists('userGroups', $values)) {
			$userGroups = is_array($values['userGroups']) ? $values['userGroups'] : [];
			$values['userGroups'] = array_values(array_unique(array_filter(
				$userGroups,
				static fn(mixed $uid): bool => is_string($uid) && $uid !== '',
			)));
		}

		if (array_key_exists('days', $values)) {
			$days = is_array($values['days']) ? $values['days'] : [];
			$days = array_unique(array_map(static fn(mixed $day): int => is_scalar($day) ? (int)$day : 0, $days));
			sort($days);
			$values['days'] = $days;
		}

		foreach (['timeFrom', 'timeTo'] as $time) {
			if (isset($values[$time]) && is_string($values[$time])) {
				// Browsers post seconds along once a time field has them
				$values[$time] = substr(trim($values[$time]), 0, 5);
			}
		}

		parent::setAttributes($values, $safeOnly);
	}

	/**
	 * Turns patterns into what request paths are compared with: no surrounding slashes, and `/` for the homepage.
	 *
	 * @return string[]
	 */
	public static function normalizeUris(mixed $uris): array
	{
		if (is_string($uris)) {
			$uris = preg_split('/\R/', $uris) ?: [];
		}

		if (!is_array($uris)) {
			return [];
		}

		$normalized = [];

		foreach ($uris as $uri) {
			if (!is_string($uri) || trim($uri) === '') {
				continue;
			}

			$uri = trim(trim($uri), '/');
			$normalized[] = $uri === '' ? '/' : $uri;
		}

		return array_values(array_unique($normalized));
	}

	/**
	 * @return array<string, mixed> What is stored for the group
	 */
	public function toStorage(): array
	{
		return [
			...$this->toArray(),
			'startDate' => DateTimeHelper::toIso8601($this->startDate) ?: null,
			'endDate' => DateTimeHelper::toIso8601($this->endDate) ?: null,
		];
	}

	/**
	 * @return array<mixed>
	 */
	protected function defineRules(): array
	{
		return [
			[['devices'], 'in', 'range' => Device::values()],
			[['audience'], 'in', 'range' => Audience::values()],
			[['userGroups'], 'each', 'rule' => ['match', 'pattern' => '/^' . StringHelper::UUID_PATTERN . '$/']],
			[['uriMode'], 'in', 'range' => UriMode::values()],
			[['uris'], 'each', 'rule' => ['string', 'max' => 255]],
			// Checked when blank too, as blank is exactly what's wrong with it
			[['uris'], 'validateUris', 'skipOnEmpty' => false],
			[['startDate', 'endDate'], 'safe'],
			[['endDate'], 'validateDateRange'],
			[['scheduled'], 'boolean'],
			[['days'], 'each', 'rule' => ['in', 'range' => range(1, 7)]],
			[['days'], 'validateDays', 'skipOnEmpty' => false],
			[['timeFrom', 'timeTo'], 'required'],
			[['timeFrom', 'timeTo'], 'match', 'pattern' => '/^([01]\d|2[0-3]):[0-5]\d$/', 'message' => Craft::t(Plugin::HANDLE, '{attribute} must be a time of day, like 09:00.')],
			[['delay'], 'integer', 'min' => 0, 'max' => 3_600],
			[['scrollPercent'], 'integer', 'min' => 0, 'max' => 100],
			[['hideOnScrollBack'], 'boolean'],
		];
	}

	public function validateUris(string $attribute): void
	{
		if ($this->getUriMode() !== UriMode::All && $this->uris === []) {
			$this->addError($attribute, Craft::t(Plugin::HANDLE, 'List at least one page.'));
		}
	}

	public function validateDateRange(string $attribute): void
	{
		if ($this->startDate !== null && $this->endDate !== null && $this->endDate <= $this->startDate) {
			$this->addError($attribute, Craft::t(Plugin::HANDLE, 'The end has to come after the start.'));
		}
	}

	public function validateDays(string $attribute): void
	{
		if ($this->scheduled && $this->days === []) {
			$this->addError($attribute, Craft::t(Plugin::HANDLE, 'Pick at least one day.'));
		}
	}

	/**
	 * @return array<string, string>
	 */
	public function attributeLabels(): array
	{
		return [
			'devices' => Craft::t(Plugin::HANDLE, 'Devices'),
			'audience' => Craft::t(Plugin::HANDLE, 'Visitors'),
			'userGroups' => Craft::t(Plugin::HANDLE, 'User groups'),
			'uriMode' => Craft::t(Plugin::HANDLE, 'Pages'),
			'uris' => Craft::t(Plugin::HANDLE, 'Page URIs'),
			'startDate' => Craft::t(Plugin::HANDLE, 'Show from'),
			'endDate' => Craft::t(Plugin::HANDLE, 'Show until'),
			'scheduled' => Craft::t(Plugin::HANDLE, 'Only at certain hours'),
			'days' => Craft::t(Plugin::HANDLE, 'Days'),
			'timeFrom' => Craft::t(Plugin::HANDLE, 'From'),
			'timeTo' => Craft::t(Plugin::HANDLE, 'Until'),
			'delay' => Craft::t(Plugin::HANDLE, 'Delay'),
			'scrollPercent' => Craft::t(Plugin::HANDLE, 'Scroll distance'),
			'hideOnScrollBack' => Craft::t(Plugin::HANDLE, 'Hide again when scrolling back up'),
		];
	}
}
