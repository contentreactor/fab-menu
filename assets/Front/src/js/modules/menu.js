// The main button of a group, and the buttons it opens.

/** How long a hover-opened menu stays once the pointer has left, so a diagonal move to a label doesn't close it. */
const HOVER_GRACE = 250

export class Menu {
	/**
	 * @param {HTMLElement} group
	 * @param {{trigger?: 'click'|'hover', sticky?: boolean}} [config]
	 * @param {{win?: Window}} [env] Stand-ins for the tests
	 */
	constructor(group, config = {}, env = {}) {
		this.group = group
		this.win = env.win ?? window
		this.button = group.querySelector('.crfab-trigger')
		this.items = group.querySelector('.crfab__items')
		this.closeTimer = null

		if (!this.button || !this.items) {
			return
		}

		this.button.addEventListener('click', () => this.toggle())

		group.addEventListener('keydown', event => {
			if (event.key === 'Escape' && this.isOpen()) {
				event.stopPropagation()
				this.close()
				this.button.focus()
			}
		})

		// A click or a tab that lands anywhere else closes the menu, unless the group is told to stay open, which
		// the preview in the control panel does
		if (!config.sticky) {
			this.win.document.addEventListener('click', event => {
				if (this.isOpen() && !group.contains(event.target)) {
					this.close()
				}
			})

			group.addEventListener('focusout', event => {
				if (this.isOpen() && event.relatedTarget && !group.contains(event.relatedTarget)) {
					this.close()
				}
			})

			// Tabbing on from the last button leaves the menu too. A group is the last thing on the page, so the
			// focus usually goes on to the browser itself, which the focusout above can't tell from a switch to
			// another window.
			group.addEventListener('keydown', event => {
				if (event.key === 'Tab' && !event.shiftKey && this.isOpen() && event.target === this.lastButton()) {
					this.close()
				}
			})
		}

		if (config.trigger === 'hover') {
			// Mice only: a touch fires these too, right before the click that would then close the menu again
			group.addEventListener('pointerenter', event => {
				if (event.pointerType === 'mouse') {
					this.win.clearTimeout(this.closeTimer)
					this.open()
				}
			})

			group.addEventListener('pointerleave', event => {
				if (event.pointerType === 'mouse') {
					this.win.clearTimeout(this.closeTimer)
					this.closeTimer = this.win.setTimeout(() => this.close(), HOVER_GRACE)
				}
			})
		}
	}

	isOpen() {
		return this.group.classList.contains('is-open')
	}

	/**
	 * @returns {HTMLElement|null} The last of the buttons the menu opens
	 */
	lastButton() {
		const buttons = this.items.querySelectorAll('.crfab-button')

		return buttons.length ? buttons[buttons.length - 1] : null
	}

	open() {
		this.set(true)
	}

	close() {
		this.set(false)
	}

	toggle() {
		this.set(!this.isOpen())
	}

	set(open) {
		if (!this.button || open === this.isOpen()) {
			return
		}

		this.group.classList.toggle('is-open', open)
		this.button.setAttribute('aria-expanded', open ? 'true' : 'false')
		this.group.dispatchEvent(new CustomEvent(open ? 'crfab:open' : 'crfab:close', { bubbles: true }))
	}
}
