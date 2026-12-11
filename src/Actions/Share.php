<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Actions;

use ContentReactor\FabMenu\Models\Button;
use ContentReactor\FabMenu\Plugin;
use Craft;

/**
 * Opens the device's share sheet for the current page, and copies its link where there isn't one.
 */
class Share extends ScriptAction
{
	public function handle(): string
	{
		return 'share';
	}

	public function name(): string
	{
		return Craft::t(Plugin::HANDLE, 'Share this page');
	}

	public function icon(): string
	{
		return 'share';
	}

	public function optionFields(): array
	{
		return [
			[
				'name' => 'feedback',
				'type' => 'text',
				'label' => Craft::t(Plugin::HANDLE, 'Confirmation'),
				'instructions' => Craft::t(Plugin::HANDLE, 'Shown in place of the label once the link has been copied.'),
				'placeholder' => Craft::t(Plugin::HANDLE, 'Link copied'),
			],
		];
	}

	public function attributes(Button $button): array
	{
		return [
			...parent::attributes($button),
			'data-crfab-feedback' => trim((string)$button->getOption('feedback')) ?: Craft::t(Plugin::HANDLE, 'Link copied'),
		];
	}

	protected function behavior(): string
	{
		return 'share';
	}
}
