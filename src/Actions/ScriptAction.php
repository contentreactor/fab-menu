<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Actions;

use ContentReactor\FabMenu\Models\Button;
use ContentReactor\FabMenu\Plugin;
use Craft;

/**
 * An action the front end script carries out, rather than a link the browser follows.
 *
 * The button is rendered as a `<button>` with the behavior's name in `data-crfab-action`, which the script
 * looks up among its own behaviors and the ones registered with `FabMenu.registerAction()`.
 */
abstract class ScriptAction extends Action
{
	/**
	 * @return string The name the front end script knows the behavior by
	 */
	abstract protected function behavior(): string;

	public function category(): string
	{
		return Craft::t(Plugin::HANDLE, 'Page');
	}

	public function valueField(): ?array
	{
		return null;
	}

	public function attributes(Button $button): array
	{
		return [
			'data-crfab-action' => $this->behavior(),
		];
	}
}
