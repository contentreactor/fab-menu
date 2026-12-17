<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Actions;

use ContentReactor\FabMenu\Models\Button;
use ContentReactor\FabMenu\Plugin;
use Craft;

/**
 * Opens a WhatsApp chat.
 */
class WhatsApp extends Action
{
	public function handle(): string
	{
		return 'whatsapp';
	}

	public function name(): string
	{
		return 'WhatsApp';
	}

	public function defaultLabel(): string
	{
		return Craft::t(Plugin::HANDLE, 'Chat on WhatsApp');
	}

	public function category(): string
	{
		return Craft::t(Plugin::HANDLE, 'Contact');
	}

	public function icon(): string
	{
		return 'whatsapp';
	}

	public function valueField(): ?array
	{
		return [
			'label' => Craft::t(Plugin::HANDLE, 'Phone number'),
			'placeholder' => '+43 660 1234567',
			'instructions' => Craft::t(Plugin::HANDLE, 'With the country code, as WhatsApp only finds numbers in their international form.'),
			'type' => 'tel',
		];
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

	public function validate(Button $button): void
	{
		parent::validate($button);
		$this->validateNumber($button);
	}

	public function url(Button $button): ?string
	{
		// wa.me takes the number without the plus, or the zeros that stand in for it
		$number = $this->normalizeNumber($button->value, false);

		if ($number === '') {
			return null;
		}

		return 'https://wa.me/' . $number . $this->query([
			'text' => (string)$button->getOption('message'),
		]);
	}

	public function attributes(Button $button): array
	{
		return $this->newTab();
	}
}
