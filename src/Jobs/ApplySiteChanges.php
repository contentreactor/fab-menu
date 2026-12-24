<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Jobs;

use ContentReactor\FabMenu\Plugin;
use Craft;
use craft\queue\BaseJob;

/**
 * Brings the groups up to date with the sites after one was added, changed or deleted, see
 * {@see \ContentReactor\FabMenu\Services\Groups::applySiteChanges()}.
 */
class ApplySiteChanges extends BaseJob
{
	public function execute($queue): void
	{
		Plugin::getInstance()->getGroups()->applySiteChanges();
	}

	protected function defaultDescription(): ?string
	{
		return Craft::t(Plugin::HANDLE, 'Updating the sites of the FAB Menu groups');
	}
}
