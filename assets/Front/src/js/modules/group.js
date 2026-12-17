// One group on the page: its menu, its buttons' behaviors, when it shows, and how the keyboard gets to it.

import { runAction } from './actions.js'
import { direct } from './attention.js'
import { keepClear } from './clear.js'
import { Menu } from './menu.js'
import { reveal } from './reveal.js'
import { skipLink } from './skip.js'

/**
 * @param {HTMLElement} group
 * @returns {object} What the markup says about the group. Empty for groups that say nothing, or nothing readable.
 */
export function readConfig(group) {
	try {
		const config = JSON.parse(group.dataset.crfabConfig || '{}')

		return config && typeof config === 'object' && !Array.isArray(config) ? config : {}
	} catch {
		return {}
	}
}

/**
 * Tells whoever listens that a button was pressed: a `crfab:click` event on the button, which bubbles, and an
 * entry in the data layer where the plugin's settings ask for one.
 */
export function track(button, group, config, win = window) {
	const label = button.querySelector('.crfab-button__label')
	const detail = {
		group: group.dataset.crfab || '',
		type: button.dataset.crfabType || '',
		label: label ? label.textContent.trim() : '',
		url: button.getAttribute('href') || '',
	}

	button.dispatchEvent(new CustomEvent('crfab:click', { bubbles: true, detail }))

	if (config.track) {
		win.dataLayer = win.dataLayer || []
		win.dataLayer.push({
			event: config.track,
			fab_group: detail.group,
			fab_type: detail.type,
			fab_label: detail.label,
			fab_url: detail.url,
		})
	}
}

/**
 * Brings a group to life. Safe to call again for a group that already is.
 *
 * @param {HTMLElement} group
 * @param {{win?: Window, now?: () => Date}} [env] Stand-ins for the tests
 * @returns {{group: HTMLElement, config: object, menu: Menu|null, update: () => void, attention: object|null,
 *   skipLink: HTMLAnchorElement|null}}
 */
export function initGroup(group, env = {}) {
	if (group.crfab) {
		return group.crfab
	}

	const win = env.win ?? window
	const config = readConfig(group)
	const menu = group.querySelector('.crfab-trigger') ? new Menu(group, config, env) : null

	group.addEventListener('click', event => {
		const button = event.target.closest ? event.target.closest('.crfab-button') : null

		if (!button || !group.contains(button) || button.classList.contains('crfab-trigger')) {
			return
		}

		track(button, group, config, win)

		const action = button.dataset.crfabAction

		if (action && runAction(action, { button, group, event, win })) {
			event.preventDefault()
		}

		if (menu && !config.sticky) {
			menu.close()
		}
	})

	// A menu that goes away open would come back open, with nobody having asked for it
	group.addEventListener('crfab:hide', event => {
		if (menu && event.target === group) {
			menu.close()
		}
	})

	// From here on the script opens the menu, and the stylesheet's fallback for pages without it stands down
	group.classList.add('crfab--js')

	group.crfab = {
		group,
		config,
		menu,
		update: reveal(group, config, env),
		attention: null,
		skipLink: null,
	}

	// Once it's settled whether the group is on the screen, which is what its animation goes by, and what its skip
	// link and the room it needs at the bottom of the screen go by
	group.crfab.attention = direct(group, config, env)
	group.crfab.skipLink = skipLink(group, config)
	keepClear(group, config, env)

	return group.crfab
}
