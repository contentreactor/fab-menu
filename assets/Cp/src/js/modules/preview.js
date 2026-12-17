// What the preview on the group edit screen needs, kept apart from the screen itself.

/**
 * What a form would post, without what tells Craft where the form goes: the preview asks another action.
 *
 * @param {HTMLFormElement} form
 * @param {string} [screen] The screen the preview is of, `desktop` or `mobile`
 * @returns {FormData}
 */
export function previewData(form, screen = 'desktop') {
	const data = new FormData(form)

	data.delete('action')
	data.delete('redirect')
	data.set('previewScreen', screen)

	return data
}

/**
 * @param {string} name The name of a field
 * @returns {string|null} The screen a field places the group on: `mobile`, `desktop`, or `null` for the fields
 *   that have nothing to do with where the group sits
 */
export function screenOf(name) {
	const match = /^appearance\[(mobile)?(position|direction|offset[XY])\]$/i.exec(name || '')

	if (!match) {
		return null
	}

	return match[1] ? 'mobile' : 'desktop'
}

/**
 * @param {string} name The name of a field
 * @returns {boolean} Whether the field is part of the group's animation: its effect, or its design
 */
export function isAnimationField(name) {
	return /^appearance\[animation/.test(name || '')
}

/**
 * Makes the groups under a root behave for a preview: their menus open on click whatever the group's own
 * setting, as a hover would close them the moment the pointer is back on the fields, and they stay open while
 * the rest of the screen is in use. What a group does for the page it is on, a skip link and room at the bottom of
 * the screen, is for the site's pages and not the control panel's.
 *
 * @param {ParentNode} root
 */
export function pinMenus(root) {
	for (const group of root.querySelectorAll('[data-crfab]')) {
		let config = {}

		try {
			config = JSON.parse(group.dataset.crfabConfig || '{}') || {}
		} catch {
			config = {}
		}

		const pinned = { ...config, trigger: 'click', sticky: true }

		for (const key of ['skip', 'skipTo', 'clear']) {
			delete pinned[key]
		}

		group.dataset.crfabConfig = JSON.stringify(pinned)
	}
}

/**
 * Runs a function once things have been quiet for a while.
 *
 * @param {Function} fn
 * @param {number} wait In milliseconds
 * @returns {Function}
 */
export function debounce(fn, wait) {
	let timer

	return (...args) => {
		clearTimeout(timer)
		timer = setTimeout(() => fn(...args), wait)
	}
}
