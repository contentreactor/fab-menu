<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Actions;

use ContentReactor\FabMenu\Plugin;
use Craft;

/**
 * Scrolls back to the top of the page.
 */
class BackToTop extends ScriptAction
{
	public function handle(): string
	{
		return 'backToTop';
	}

	public function name(): string
	{
		return Craft::t(Plugin::HANDLE, 'Back to top');
	}

	public function icon(): string
	{
		return 'arrow-up';
	}

	protected function behavior(): string
	{
		return 'back-to-top';
	}
}
