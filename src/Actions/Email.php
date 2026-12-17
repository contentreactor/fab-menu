<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Actions;

use ContentReactor\FabMenu\Models\Button;
use ContentReactor\FabMenu\Plugin;
use Craft;
use yii\validators\EmailValidator;

/**
 * Starts an email.
 */
class Email extends Action
{
	public function handle(): string
	{
		return 'email';
	}

	public function name(): string
	{
		return Craft::t(Plugin::HANDLE, 'Email');
	}

	public function defaultLabel(): string
	{
		return Craft::t(Plugin::HANDLE, 'Send an email');
	}

	public function category(): string
	{
		return Craft::t(Plugin::HANDLE, 'Contact');
	}

	public function icon(): string
	{
		return 'mail';
	}

	public function valueField(): ?array
	{
		return [
			'label' => Craft::t(Plugin::HANDLE, 'Email address'),
			'placeholder' => 'hello@example.com',
			'type' => 'email',
		];
	}

	public function optionFields(): array
	{
		return [
			[
				'name' => 'subject',
				'type' => 'text',
				'label' => Craft::t(Plugin::HANDLE, 'Subject'),
			],
			[
				'name' => 'body',
				'type' => 'textarea',
				'label' => Craft::t(Plugin::HANDLE, 'Message'),
				'instructions' => Craft::t(Plugin::HANDLE, 'Filled in for the visitor, who can change it before sending.'),
			],
		];
	}

	public function validate(Button $button): void
	{
		parent::validate($button);

		$address = trim($button->value);

		if ($address !== '' && !(new EmailValidator())->validate($address)) {
			$button->addError('value', Craft::t(Plugin::HANDLE, '{value} is not an email address.', [
				'value' => $address,
			]));
		}
	}

	public function url(Button $button): ?string
	{
		$address = trim($button->value);

		if ($address === '') {
			return null;
		}

		return 'mailto:' . $address . $this->query([
			'subject' => (string)$button->getOption('subject'),
			'body' => (string)$button->getOption('body'),
		]);
	}
}
