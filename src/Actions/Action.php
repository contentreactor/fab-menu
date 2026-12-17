<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Actions;

use ContentReactor\FabMenu\Models\Button;
use ContentReactor\FabMenu\Plugin;
use Craft;

/**
 * The defaults most actions share: a required value, no options, and nothing beyond a link.
 */
abstract class Action implements ActionInterface
{
	public function category(): string
	{
		return Craft::t(Plugin::HANDLE, 'Links');
	}

	public function icon(): string
	{
		return 'link';
	}

	/**
	 * @return string What a button says on the site when its label is blank: what pressing it does, as the name of
	 *   an action doesn't always say. An action that has no method like this goes by its name.
	 */
	public function defaultLabel(): string
	{
		return $this->name();
	}

	public function optionFields(): array
	{
		return [];
	}

	public function validate(Button $button): void
	{
		$field = $this->valueField();

		if ($field !== null && ($field['required'] ?? true) && trim($button->value) === '') {
			$button->addError('value', Craft::t(Plugin::HANDLE, '{label} cannot be blank.', [
				'label' => $field['label'],
			]));
		}
	}

	public function url(Button $button): ?string
	{
		return null;
	}

	public function attributes(Button $button): array
	{
		return [];
	}

	/**
	 * A phone number as dialers and chat links want it: digits, with the leading plus kept.
	 */
	protected function normalizeNumber(string $number, bool $keepPlus = true): string
	{
		$number = trim($number);
		$plus = $keepPlus && str_starts_with($number, '+') ? '+' : '';

		// A leading 00 is how the plus is dialed from most countries
		if ($plus === '' && str_starts_with($number, '00') && !$keepPlus) {
			$number = substr($number, 2);
		}

		return $plus . preg_replace('/\D+/', '', $number);
	}

	protected function validateNumber(Button $button): void
	{
		if (trim($button->value) !== '' && strlen($this->normalizeNumber($button->value, false)) < 3) {
			$button->addError('value', Craft::t(Plugin::HANDLE, '{value} is not a phone number.', [
				'value' => $button->value,
			]));
		}
	}

	/**
	 * Builds a query string the way `mailto:` and `sms:` links want it, with spaces as `%20` rather than `+`.
	 *
	 * @param array<string, string> $params Blank ones are left out
	 */
	protected function query(array $params): string
	{
		$params = array_filter($params, static fn(string $value): bool => trim($value) !== '');

		return $params === [] ? '' : '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
	}

	/**
	 * @return array<string, string> What sends a link to another site into a new tab
	 */
	protected function newTab(): array
	{
		return [
			'target' => '_blank',
			'rel' => 'noopener noreferrer',
		];
	}
}
