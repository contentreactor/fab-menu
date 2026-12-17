<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Actions;

use ContentReactor\FabMenu\Models\Button;
use ContentReactor\FabMenu\Plugin;
use Craft;

/**
 * Opens a Messenger chat with a Facebook page.
 */
class Messenger extends Telegram
{
	public function handle(): string
	{
		return 'messenger';
	}

	public function name(): string
	{
		return 'Messenger';
	}

	public function defaultLabel(): string
	{
		return Craft::t(Plugin::HANDLE, 'Chat on Messenger');
	}

	public function icon(): string
	{
		return 'messenger';
	}

	public function valueField(): ?array
	{
		return [
			'label' => Craft::t(Plugin::HANDLE, 'Page username'),
			'placeholder' => 'pagename',
			'instructions' => Craft::t(Plugin::HANDLE, 'The username or ID of the Facebook page, as it appears in the page’s URL.'),
		];
	}

	public function validate(Button $button): void
	{
		Action::validate($button);

		$username = $this->username($button->value);

		// Page usernames may have periods in them, which Telegram's can't
		if (trim($button->value) !== '' && preg_match('/^[A-Za-z0-9.\-_]{3,64}$/', $username) !== 1) {
			$button->addError('value', Craft::t(Plugin::HANDLE, '{value} is not a username.', [
				'value' => $button->value,
			]));
		}
	}

	protected function baseUrl(): string
	{
		return 'https://m.me/';
	}
}
