<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Actions;

use ContentReactor\FabMenu\Plugin;
use Craft;

/**
 * Opens the browser's print dialog.
 */
class PrintPage extends ScriptAction
{
	public function handle(): string
	{
		return 'print';
	}

	public function name(): string
	{
		return Craft::t(Plugin::HANDLE, 'Print this page');
	}

	public function icon(): string
	{
		return 'printer';
	}

	protected function behavior(): string
	{
		return 'print';
	}
}
