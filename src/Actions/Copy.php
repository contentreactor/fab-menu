<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Actions;

use ContentReactor\FabMenu\Models\Button;
use ContentReactor\FabMenu\Plugin;
use Craft;

/**
 * Copies a text to the clipboard: a voucher code, an address, or the link of the current page.
 */
class Copy extends ScriptAction
{
	public function handle(): string
	{
		return 'copy';
	}

	public function name(): string
	{
		return Craft::t(Plugin::HANDLE, 'Copy to clipboard');
	}

	public function icon(): string
	{
		return 'copy';
	}

	public function valueField(): ?array
	{
		return [
			'label' => Craft::t(Plugin::HANDLE, 'Text to copy'),
			'instructions' => Craft::t(Plugin::HANDLE, 'Leave blank to copy the link of the page the visitor is on.'),
			'required' => false,
		];
	}

	public function optionFields(): array
	{
		return [
			[
				'name' => 'feedback',
				'type' => 'text',
				'label' => Craft::t(Plugin::HANDLE, 'Confirmation'),
				'instructions' => Craft::t(Plugin::HANDLE, 'Shown in place of the label once the text has been copied.'),
				'placeholder' => Craft::t(Plugin::HANDLE, 'Copied'),
			],
		];
	}

	public function attributes(Button $button): array
	{
		return [
			...parent::attributes($button),
			'data-crfab-value' => trim($button->value) !== '' ? trim($button->value) : null,
			'data-crfab-feedback' => trim((string)$button->getOption('feedback')) ?: Craft::t(Plugin::HANDLE, 'Copied'),
		];
	}

	protected function behavior(): string
	{
		return 'copy';
	}
}
