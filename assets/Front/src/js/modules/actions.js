// What buttons do when they aren't links. Each behavior goes by the name in the button's `data-crfab-action`.

const actions = new Map()

/** How long a button says what it just did, e.g. "Copied". */
const FEEDBACK_DURATION = 2000

/**
 * Adds a behavior, or replaces the one of that name.
 *
 * @param {string} name
 * @param {(context: {button: HTMLElement, group: HTMLElement, event: Event, win: Window}) => void} handler
 */
export function registerAction(name, handler) {
	actions.set(name, handler)
}

/**
 * @returns {boolean} Whether there was a behavior of that name to run
 */
export function runAction(name, context) {
	const handler = actions.get(name)

	if (!handler) {
		return false
	}

	handler(context)

	return true
}

/**
 * Copies a text, with the old way as a fallback for pages that aren't served over HTTPS.
 *
 * @returns {Promise<boolean>} Whether it was copied
 */
export async function copyText(text, win = window) {
	try {
		if (win.navigator.clipboard && win.navigator.clipboard.writeText) {
			await win.navigator.clipboard.writeText(text)

			return true
		}
	} catch {
		// Not allowed, e.g. in an iframe without the permission: the fallback may still work
	}

	const doc = win.document
	const field = doc.createElement('textarea')
	field.value = text
	field.setAttribute('readonly', '')
	field.style.cssText = 'position:fixed;top:0;left:0;opacity:0'
	doc.body.appendChild(field)
	field.select()

	let copied = false

	try {
		copied = doc.execCommand('copy')
	} catch {
		copied = false
	}

	field.remove()

	return copied
}

/**
 * Has a button say what it just did, in place of its label, for a moment.
 */
export function confirm(button, win = window) {
	const label = button.querySelector('.crfab-button__label')
	const message = button.dataset.crfabFeedback

	if (!label || !message) {
		return
	}

	// A second press while the message is up starts its time over, without losing the real label
	if (button.crfabLabel === undefined) {
		button.crfabLabel = label.textContent
	}

	win.clearTimeout(button.crfabTimer)
	label.textContent = message
	button.classList.add('is-confirmed')

	button.crfabTimer = win.setTimeout(() => {
		label.textContent = button.crfabLabel
		button.classList.remove('is-confirmed')
		delete button.crfabLabel
	}, FEEDBACK_DURATION)
}

registerAction('back-to-top', ({ win }) => {
	const still = win.matchMedia && win.matchMedia('(prefers-reduced-motion: reduce)').matches

	win.scrollTo({ top: 0, behavior: still ? 'auto' : 'smooth' })
})

registerAction('print', ({ win }) => win.print())

registerAction('copy', async ({ button, win }) => {
	if (await copyText(button.dataset.crfabValue || win.location.href, win)) {
		confirm(button, win)
	}
})

registerAction('share', async ({ button, win }) => {
	const url = win.location.href

	if (win.navigator.share) {
		try {
			await win.navigator.share({ title: win.document.title, url })
		} catch {
			// The visitor closed the share sheet, which is theirs to do
		}

		return
	}

	if (await copyText(url, win)) {
		confirm(button, win)
	}
})
