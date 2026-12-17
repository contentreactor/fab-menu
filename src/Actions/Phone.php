<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Actions;

use ContentReactor\FabMenu\Models\Button;
use ContentReactor\FabMenu\Plugin;
use Craft;

/**
 * Starts a call.
 */
class Phone extends Action
{
	public function handle(): string
	{
		return 'phone';
	}

	public function name(): string
	{
		return Craft::t(Plugin::HANDLE, 'Phone call');
	}

	public function defaultLabel(): string
	{
		return Craft::t(Plugin::HANDLE, 'Call');
	}

	public function category(): string
	{
		return Craft::t(Plugin::HANDLE, 'Contact');
	}

	public function icon(): string
	{
		return 'phone';
	}

	public function valueField(): ?array
	{
		return [
			'label' => Craft::t(Plugin::HANDLE, 'Phone number'),
			'placeholder' => '+43 1 234 5678',
			'instructions' => Craft::t(Plugin::HANDLE, 'With the country code, so the number works from abroad.'),
			'type' => 'tel',
		];
	}

	public function validate(Button $button): void
	{
		parent::validate($button);
		$this->validateNumber($button);
	}

	public function url(Button $button): ?string
	{
		$number = $this->normalizeNumber($button->value);

		return $number !== '' ? 'tel:' . $number : null;
	}
}
