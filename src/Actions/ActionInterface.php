<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Actions;

use ContentReactor\FabMenu\Models\Button;

/**
 * What pressing a button does: where it links to, or which behavior the front end script runs for it.
 *
 * Register your own with {@see \ContentReactor\FabMenu\Services\Actions::EVENT_REGISTER_ACTIONS}.
 * Extending {@see Action} leaves only the handle, the name and the URL to write.
 */
interface ActionInterface
{
	/**
	 * @return string What buttons store as their type, e.g. `whatsapp`
	 */
	public function handle(): string;

	/**
	 * @return string The translated name editors pick the action by
	 */
	public function name(): string;

	/**
	 * @return string The translated heading the action is listed under
	 */
	public function category(): string;

	/**
	 * @return string The handle of the icon buttons get when they don't pick their own
	 */
	public function icon(): string;

	/**
	 * Describes the field the button's value is entered in, or `null` for actions that take no value.
	 *
	 * @return array{label: string, placeholder?: string, instructions?: string, required?: bool, type?: string}|null
	 */
	public function valueField(): ?array;

	/**
	 * Describes the action's own options, which are stored with the button and read with {@see Button::getOption()}.
	 *
	 * Options are stored for each site. The ones that are texts, like a message, are translated along with the
	 * button's label, as the group's text translation method says. The others are the same on every site.
	 *
	 * @return list<array{name: string, type: string, label: string, instructions?: string, placeholder?: string, default?: mixed, translatable?: bool}>
	 *   `type` is `text`, `textarea` or `lightswitch`. `translatable` says whether the option is a text, which by
	 *   default the ones of `text` and `textarea` fields are.
	 */
	public function optionFields(): array;

	/**
	 * Validates the button's value and options, adding errors to the button.
	 */
	public function validate(Button $button): void;

	/**
	 * @return string|null What the button links to. Buttons without a URL are rendered as `<button>` elements,
	 *   for the front end script to act on.
	 */
	public function url(Button $button): ?string;

	/**
	 * @return array<string, mixed> Attributes for the button's element, e.g. `target`, or the `data-crfab-action`
	 *   the front end script goes by
	 */
	public function attributes(Button $button): array;
}
