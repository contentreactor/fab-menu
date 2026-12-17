<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Actions;

use ContentReactor\FabMenu\Models\Button;
use ContentReactor\FabMenu\Plugin;
use Craft;
use craft\helpers\{
	App,
	UrlHelper,
};

/**
 * Links to a URL: another site, a page of this one, or an anchor on the current page.
 */
class Url extends Action
{
	/**
	 * @var list<string> The schemes a URL may have. Anything else, `javascript:` above all, is turned down.
	 */
	public const SCHEMES = ['http', 'https', 'mailto', 'tel', 'sms'];

	public function handle(): string
	{
		return 'url';
	}

	public function name(): string
	{
		return Craft::t(Plugin::HANDLE, 'Link');
	}

	public function defaultLabel(): string
	{
		return Craft::t(Plugin::HANDLE, 'Open the link');
	}

	public function valueField(): ?array
	{
		return [
			'label' => Craft::t(Plugin::HANDLE, 'URL'),
			'placeholder' => 'https://example.com',
			'instructions' => Craft::t(Plugin::HANDLE, 'A full URL, a path on this site like `contact`, an anchor like `#contact`, or a reference tag like `{entry:123:url}`.'),
		];
	}

	public function optionFields(): array
	{
		return [
			[
				'name' => 'newTab',
				'type' => 'lightswitch',
				'label' => Craft::t(Plugin::HANDLE, 'Open in a new tab'),
				'default' => false,
			],
		];
	}

	public function validate(Button $button): void
	{
		parent::validate($button);

		$scheme = $this->scheme(trim($button->value));

		if ($scheme !== null && !in_array($scheme, self::SCHEMES, true)) {
			$button->addError('value', Craft::t(Plugin::HANDLE, 'Links can’t use the {scheme} scheme.', [
				'scheme' => $scheme . ':',
			]));
		}
	}

	public function url(Button $button): ?string
	{
		$value = trim($button->value);

		if ($value === '') {
			return null;
		}

		// Environment variables and aliases first, then reference tags, as either may hold the other's result
		$value = (string)App::parseEnv($value);
		$value = trim(Craft::$app->getElements()->parseRefs($value));

		if ($value === '') {
			return null;
		}

		// What a reference tag or variable resolved to is held to the same schemes as what was typed
		$scheme = $this->scheme($value);

		if ($scheme !== null) {
			return in_array($scheme, self::SCHEMES, true) ? $value : null;
		}

		// Anchors, queries, and root and protocol relative URLs are as complete as they get
		if (in_array($value[0], ['#', '?', '/'], true)) {
			return $value;
		}

		return UrlHelper::siteUrl($value);
	}

	public function attributes(Button $button): array
	{
		return $button->getOption('newTab') ? $this->newTab() : [];
	}

	private function scheme(string $value): ?string
	{
		return preg_match('/^([a-z][a-z0-9+.\-]*):/i', $value, $match) === 1 ? strtolower($match[1]) : null;
	}
}
