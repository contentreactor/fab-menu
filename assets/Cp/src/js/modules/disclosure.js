// A button that shows and hides a panel, the way the preview on the group edit screen is put away.

/**
 * Has a button show and hide a panel. The panel stays the way it is until the button is used again, or until
 * Escape is pressed on the button or in the panel: a click somewhere else leaves it alone, as what it shows goes
 * along with the rest of the screen.
 *
 * @param {HTMLElement} button
 * @param {HTMLElement} panel
 * @param {{open?: boolean, onToggle?: (open: boolean) => void}} [options] Whether the panel starts out shown,
 *   and who to tell each time it is shown or hidden after that
 * @returns {{isOpen: () => boolean, open: () => void, close: () => void, toggle: () => void}}
 */
export function disclosure(button, panel, options = {}) {
	let open = false

	const show = next => {
		open = Boolean(next)
		button.setAttribute('aria-expanded', String(open))
		panel.hidden = !open
	}

	const set = next => {
		if (Boolean(next) === open) {
			return
		}

		show(next)

		if (options.onToggle) {
			options.onToggle(open)
		}
	}

	const onKeydown = event => {
		// A group in the panel has a use for Escape itself: it closes its menu with it
		if (event.key !== 'Escape' || !open || event.target.closest('[data-crfab]')) {
			return
		}

		set(false)
		button.focus()
	}

	button.addEventListener('click', () => set(!open))
	button.addEventListener('keydown', onKeydown)
	panel.addEventListener('keydown', onKeydown)

	show(options.open)

	return {
		isOpen: () => open,
		open: () => set(true),
		close: () => set(false),
		toggle: () => set(!open),
	}
}
