<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Models;

use Craft;
use craft\helpers\DateTimeHelper;
use craft\models\UserGroup;
use DateTime;

/**
 * What a group's rules are checked against: the site, the page, the visitor and the time.
 */
class RequestContext
{
	/**
	 * @param int|null $siteId The site the page belongs to
	 * @param string $uri The path of the page, without surrounding slashes. Blank for the homepage.
	 * @param bool $loggedIn Whether the visitor is logged in
	 * @param DateTime $now The moment the page is rendered
	 * @param string[] $userGroups The UIDs of the user groups the visitor is a member of
	 */
	public function __construct(
		public ?int $siteId,
		public string $uri,
		public bool $loggedIn,
		public DateTime $now,
		public array $userGroups = [],
	) {
		$this->uri = trim($this->uri, '/');
	}

	/**
	 * The context of the request being handled.
	 */
	public static function current(): self
	{
		$request = Craft::$app->getRequest();
		$user = $request->getIsConsoleRequest() ? null : Craft::$app->getUser()->getIdentity();

		return new self(
			siteId: Craft::$app->getSites()->getCurrentSite()->id,
			uri: $request->getIsConsoleRequest() ? '' : $request->getPathInfo(),
			loggedIn: $user !== null,
			now: DateTimeHelper::now(),
			userGroups: array_map(static fn(UserGroup $group): string => (string)$group->uid, $user?->getGroups() ?? []),
		);
	}
}
