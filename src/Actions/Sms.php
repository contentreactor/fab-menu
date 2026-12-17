<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Actions;

use ContentReactor\FabMenu\Models\Button;
use ContentReactor\FabMenu\Plugin;
use Craft;

/**
 * Starts a text message.
 */
class Sms extends Phone
{
	public function handle(): string
	{
		return 'sms';
	}

	public function name(): string
	{
		return Craft::t(Plugin::HANDLE, 'Text message (SMS)');
	}

	public function defaultLabel(): string
	{
		return Craft::t(Plugin::HANDLE, 'Send a text message');
	}

	public function icon(): string
	{
		return 'message';
	}

	public function optionFields(): array
	{
		return [
			[
				'name' => 'message',
				'type' => 'textarea',
				'label' => Craft::t(Plugin::HANDLE, 'Message'),
				'instructions' => Craft::t(Plugin::HANDLE, 'Filled in for the visitor, who can change it before sending.'),
			],
		];
	}

	public function url(Button $button): ?string
	{
		$number = $this->normalizeNumber($button->value);

		if ($number === '') {
			return null;
		}

		$message = trim((string)$button->getOption('message'));

		// `?&body=` is the one spelling both Android and iOS read the message from
		return 'sms:' . $number . ($message !== '' ? '?&body=' . rawurlencode($message) : '');
	}
}
