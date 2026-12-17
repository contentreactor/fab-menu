<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Actions;

use ContentReactor\FabMenu\Models\Button;
use ContentReactor\FabMenu\Plugin;
use Craft;

/**
 * Opens a Telegram chat.
 */
class Telegram extends Action
{
	public function handle(): string
	{
		return 'telegram';
	}

	public function name(): string
	{
		return 'Telegram';
	}

	public function defaultLabel(): string
	{
		return Craft::t(Plugin::HANDLE, 'Chat on Telegram');
	}

	public function category(): string
	{
		return Craft::t(Plugin::HANDLE, 'Contact');
	}

	public function icon(): string
	{
		return 'send';
	}

	public function valueField(): ?array
	{
		return [
			'label' => Craft::t(Plugin::HANDLE, 'Username'),
			'placeholder' => 'username',
			'instructions' => Craft::t(Plugin::HANDLE, 'The username of the account, channel or bot, without the @.'),
		];
	}

	public function validate(Button $button): void
	{
		parent::validate($button);

		$username = $this->username($button->value);

		if (trim($button->value) !== '' && preg_match('/^\+?[A-Za-z0-9_]{3,64}$/', $username) !== 1) {
			$button->addError('value', Craft::t(Plugin::HANDLE, '{value} is not a username.', [
				'value' => $button->value,
			]));
		}
	}

	public function url(Button $button): ?string
	{
		$username = $this->username($button->value);

		return $username !== '' ? $this->baseUrl() . rawurlencode($username) : null;
	}

	public function attributes(Button $button): array
	{
		return $this->newTab();
	}

	protected function baseUrl(): string
	{
		return 'https://t.me/';
	}

	/**
	 * The username out of whatever was pasted: `@name`, `t.me/name` or a whole link.
	 */
	protected function username(string $value): string
	{
		$value = trim($value);
		$value = (string)preg_replace('#^(https?://)?(www\.)?(t\.me|telegram\.me|m\.me|messenger\.com/t)/#i', '', $value);

		return ltrim(rtrim($value, '/'), '@');
	}
}
