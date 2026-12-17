// Keeps what has the focus out from behind the groups. The page gets room at the bottom of the screen for the groups
// there, which the browser keeps clear when it scrolls to what the Tab key moves to. Where that isn't enough, say for
// a link that is only partly behind a group, the page is scrolled until it no longer is, and a page that can't
// scroll that far gets the room at its end.

/** The space kept between a group and what has the focus, in pixels */
const MARGIN = 16

/** The groups that keep the focus clear of themselves */
const groups = new Set()

/**
 * @param {HTMLElement} group
 * @param {{clear?: boolean}} config
 * @param {{win?: Window}} [env] Stand-ins for the tests
 */
export function keepClear(group, config, env = {}) {
	if (!config.clear) {
		return
	}

	const win = env.win ?? window
	const update = () => updateClearance(win)

	groups.add(group)

	group.addEventListener('crfab:show', update)
	group.addEventListener('crfab:hide', update)
	win.addEventListener('resize', update, { passive: true })

	// Once the browser has scrolled to the element itself, as far as it was going to
	group.ownerDocument.addEventListener('focusin', event => {
		win.requestAnimationFrame(() => uncover(group, event.target, win))
	})

	update()
}

/**
 * Gives the page as much room at the bottom of the screen as the group there that needs the most: in
 * `--crfab-clearance` on the root element, which the plugin's CSS makes its `scroll-padding-bottom` while the
 * element has the `crfab-clear` class.
 *
 * @param {Window} [win]
 */
export function updateClearance(win = window) {
	const doc = win.document
	let room = 0

	for (const group of groups) {
		if (!group.isConnected) {
			groups.delete(group)
		} else if (group.ownerDocument === doc) {
			room = Math.max(room, clearance(group, win))
		}
	}

	const root = doc.documentElement

	if (room > 0) {
		root.style.setProperty('--crfab-clearance', `${room}px`)
		root.classList.add('crfab-clear')
	} else {
		root.style.removeProperty('--crfab-clearance')
		root.classList.remove('crfab-clear')
	}
}

/**
 * @returns {number} The room, in pixels, a group needs at the bottom of the screen. None for a group in the upper
 *   half, which shares the top with the site's header, and pages keep room for that in their own way.
 */
function clearance(group, win) {
	const box = area(group)

	if (!box || box.top < win.innerHeight / 2) {
		return 0
	}

	return Math.ceil(win.innerHeight - box.top + MARGIN)
}

/**
 * @param {HTMLElement} group
 * @returns {{top: number, right: number, bottom: number, left: number}|null} Where a group's buttons are on the
 *   screen: only the main button of a menu that is closed. `null` for a group that isn't on the screen.
 */
export function area(group) {
	if (group.hidden) {
		return null
	}

	const trigger = group.querySelector('.crfab-trigger')
	const buttons =
		trigger && !group.classList.contains('is-open') ? [trigger] : group.querySelectorAll('.crfab-button')
	let box = null

	for (const button of buttons) {
		const rect = button.getBoundingClientRect()

		// Nothing to see, e.g. on the devices the group isn't for
		if (!rect.width || !rect.height) {
			continue
		}

		box = box
			? {
					top: Math.min(box.top, rect.top),
					right: Math.max(box.right, rect.right),
					bottom: Math.max(box.bottom, rect.bottom),
					left: Math.min(box.left, rect.left),
				}
			: { top: rect.top, right: rect.right, bottom: rect.bottom, left: rect.left }
	}

	return box
}

/**
 * Scrolls an element that has the keyboard's focus out from behind a group: up past it or down past it, whichever
 * is the shorter way and leaves the element on the screen. One that is too tall for either stays where it is.
 */
function uncover(group, element, win) {
	if (
		!group.isConnected ||
		!element ||
		!element.getBoundingClientRect ||
		group.contains(element) ||
		!hasKeyboardFocus(element)
	) {
		return
	}

	const box = area(group)

	if (!box) {
		return
	}

	const rect = element.getBoundingClientRect()

	if (rect.bottom <= box.top || rect.top >= box.bottom || rect.right <= box.left || rect.left >= box.right) {
		return
	}

	// How far the page would scroll down for the element to be above the group, and up for it to be below
	const down = rect.bottom - box.top + MARGIN
	const up = box.bottom - rect.top + MARGIN
	const ways = []

	if (rect.top - down >= 0) {
		ways.push(down)
	}

	if (rect.bottom + up <= win.innerHeight) {
		ways.push(-up)
	}

	if (!ways.length) {
		return
	}

	const by = ways.reduce((shortest, way) => (Math.abs(way) < Math.abs(shortest) ? way : shortest))

	if (by > 0) {
		extend(by, win)
	}

	win.scrollBy(0, by)
}

/**
 * Makes sure the page can scroll down as far as it is asked to, by giving it the room it lacks at its end. The end
 * of a page is where the last links often are, footers' included, and it only gets the room once the focus needs
 * it, so the page looks as it always does to everyone else.
 *
 * @param {number} by How far, in pixels
 * @param {Window} win
 */
function extend(by, win) {
	const doc = win.document
	const page = doc.scrollingElement || doc.documentElement
	const left = page.scrollHeight - win.innerHeight - (win.scrollY || 0)

	if (left >= by) {
		return
	}

	let spacer = doc.querySelector('.crfab-spacer')

	if (!spacer) {
		spacer = doc.createElement('div')
		spacer.className = 'crfab-spacer'
		spacer.setAttribute('aria-hidden', 'true')
		doc.body.append(spacer)
	}

	spacer.style.height = `${(parseFloat(spacer.style.height) || 0) + Math.ceil(by - left)}px`
}

/**
 * @returns {boolean} Whether an element has the focus from the keyboard, rather than from a click or a tap, which
 *   don't land on what can't be seen
 */
function hasKeyboardFocus(element) {
	try {
		return element.matches(':focus-visible')
	} catch {
		return true
	}
}
