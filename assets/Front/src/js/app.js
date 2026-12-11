// FAB Menu: the front end script. No dependencies, and nothing happens on pages without groups.

import { registerAction } from './modules/actions.js'
import { initGroup } from './modules/group.js'

/**
 * Brings every group under a root to life, e.g. after markup was added to the page.
 *
 * @param {ParentNode} [root]
 * @returns {object[]} The groups, each with its `menu` and its `config`
 */
function init(root = document) {
	return Array.from(root.querySelectorAll('[data-crfab]')).map(group => initGroup(group))
}

/**
 * @param {HTMLElement|string} group A group's element, or its ID
 * @returns {object|null}
 */
function get(group) {
	const element = typeof group === 'string' ? document.getElementById(group) : group

	return element && element.crfab ? element.crfab : null
}

window.FabMenu = {
	init,
	get,
	registerAction,
	open: group => get(group)?.menu?.open(),
	close: group => get(group)?.menu?.close(),
	toggle: group => get(group)?.menu?.toggle(),
}

if (document.readyState === 'loading') {
	document.addEventListener('DOMContentLoaded', () => init())
} else {
	init()
}
