<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Services;

use ContentReactor\FabMenu\Enums\{
	Audience,
	UriMode,
};
use ContentReactor\FabMenu\Events\GroupVisibilityEvent;
use ContentReactor\FabMenu\Models\{
	Group,
	RequestContext,
	Rules,
};
use ContentReactor\FabMenu\Plugin;
use yii\base\Component;

/**
 * Decides which groups a page gets: the part of their rules that is settled on the server.
 *
 * The device, the weekly schedule, the delay and the scroll distance are the browser's to check, see
 * {@see Frontend::getClientConfig()}.
 */
class Visibility extends Component
{
	/**
	 * Raised once a group's rules have been checked, with the verdict open to changes.
	 */
	public const EVENT_DEFINE_VISIBILITY = 'defineVisibility';

	/**
	 * @return Group[] The groups shown for the context, by default the current request's
	 */
	public function getVisibleGroups(?RequestContext $context = null): array
	{
		$context ??= RequestContext::current();

		return array_values(array_filter(
			Plugin::getInstance()->getGroups()->getEnabledGroups(),
			fn(Group $group): bool => $this->isVisible($group, $context),
		));
	}

	public function isVisible(Group $group, ?RequestContext $context = null): bool
	{
		$context ??= RequestContext::current();
		$visible = $this->matches($group, $context);

		if ($this->hasEventHandlers(self::EVENT_DEFINE_VISIBILITY)) {
			$event = new GroupVisibilityEvent([
				'group' => $group,
				'context' => $context,
				'visible' => $visible,
			]);
			$this->trigger(self::EVENT_DEFINE_VISIBILITY, $event);
			$visible = $event->visible;
		}

		return $visible;
	}

	/**
	 * @return bool Whether the URI is one the rules' patterns allow
	 */
	public function matchesUri(Rules $rules, string $uri): bool
	{
		$mode = $rules->getUriMode();

		if ($mode === UriMode::All) {
			return true;
		}

		$uri = trim($uri, '/');
		$listed = false;

		foreach ($rules->uris as $pattern) {
			if ($this->matchesPattern($pattern, $uri)) {
				$listed = true;

				break;
			}
		}

		return $mode === UriMode::Include ? $listed : !$listed;
	}

	private function matches(Group $group, RequestContext $context): bool
	{
		if (!$group->enabled || $group->getRenderableButtons() === []) {
			return false;
		}

		// On Lite, a group beyond the one it comes with stays off the site
		if (!Plugin::getInstance()->getGroups()->isAvailable($group)) {
			return false;
		}

		if ($group->siteId !== null && $group->siteId !== $context->siteId) {
			return false;
		}

		// Without its dates on Lite, which come with Pro
		$rules = $group->getRules()->inForce();

		$audience = match ($rules->getAudience()) {
			Audience::Everyone => true,
			Audience::Guests => !$context->loggedIn,
			// Any user, or a member of one of the user groups the rules name
			Audience::LoggedIn => $context->loggedIn && (
				$rules->userGroups === [] ||
				array_intersect($rules->userGroups, $context->userGroups) !== []
			),
		};

		if (!$audience) {
			return false;
		}

		if ($rules->startDate !== null && $context->now < $rules->startDate) {
			return false;
		}

		if ($rules->endDate !== null && $context->now >= $rules->endDate) {
			return false;
		}

		return $this->matchesUri($rules, $context->uri);
	}

	/**
	 * @param string $pattern A URI where `*` stands for anything, slashes included, and `/` alone for the homepage
	 */
	private function matchesPattern(string $pattern, string $uri): bool
	{
		$pattern = trim($pattern, '/');
		$regex = str_replace('\*', '.*', preg_quote($pattern, '#'));

		return preg_match('#^' . $regex . '$#iu', $uri) === 1;
	}
}
