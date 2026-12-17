// A link at the start of the page that takes keyboard users straight to a group, which is at the very end of it.

/** What the Tab key can stop at */
const FOCUSABLE = 'a[href], button, input, select, textarea, summary, [tabindex]'

/** The group's colors and corners the link takes on, as it sits outside the group */
const LOOKS = ['--crfab-label-bg', '--crfab-label-fg', '--crfab-label-radius']

/**
 * Gives a group its skip link, where its config asks for one. It leads to the main button of a menu, or to the first
 * button of a stack. It goes at the end of the site's own list of skip links where the config names one, right
 * after the site's first skip link where the page starts with one, and at the very start of the page otherwise.
 * The links of several groups follow each other in the order of the groups.
 *
 * @param {HTMLElement} group
 * @param {{skip?: string, skipTo?: string}} config
 * @returns {HTMLAnchorElement|null}
 */
export function skipLink(group, config) {
	const doc = group.ownerDocument
	const target = group.querySelector('.crfab-trigger') || group.querySelector('.crfab-button')

	if (!config.skip || !target || !doc.body) {
		return null
	}

	if (!target.id) {
		target.id = `${group.id || 'crfab'}-start`
	}

	const href = `#${target.id}`

	// A group that was brought to life again, e.g. after an Ajax navigation, has one link still
	for (const old of doc.querySelectorAll('.crfab-skip')) {
		if (old.getAttribute('href') !== href) {
			continue
		}

		if (old.parentElement && old.parentElement.classList.contains('crfab-skip-item')) {
			old.parentElement.remove()
		} else {
			old.remove()
		}
	}

	const link = doc.createElement('a')
	link.className = 'crfab-skip'
	link.href = href
	link.textContent = config.skip

	for (const name of LOOKS) {
		const value = group.style.getPropertyValue(name)

		if (value) {
			link.style.setProperty(name, value)
		}
	}

	// The link is there when its group is: not on the devices the group isn't for, and not while it waits
	for (const device of ['crfab--desktop-only', 'crfab--mobile-only']) {
		if (group.classList.contains(device)) {
			link.classList.add(device)
		}
	}

	link.hidden = group.hidden

	group.addEventListener('crfab:show', event => {
		if (event.target === group) {
			link.hidden = false
		}
	})

	group.addEventListener('crfab:hide', event => {
		if (event.target === group) {
			link.hidden = true
		}
	})

	// By its ID, so the link still finds a group whose markup was replaced
	link.addEventListener('click', event => {
		event.preventDefault()
		doc.getElementById(target.id)?.focus()
	})

	place(link, doc, config.skipTo)

	return link
}

/**
 * @param {HTMLAnchorElement} link
 * @param {Document} doc
 * @param {string} [selector] The site's own list of skip links
 */
function place(link, doc, selector) {
	const container = find(doc, selector)

	if (container) {
		container.append(/^(UL|OL)$/.test(container.tagName) ? item(link, doc) : link)

		return
	}

	const ours = doc.querySelectorAll('.crfab-skip')
	const first = firstFocusable(doc)

	if (ours.length) {
		after(ours[ours.length - 1], link, doc)
	} else if (first && isSkipLink(first)) {
		after(first, link, doc)
	} else {
		doc.body.prepend(link)
	}
}

/**
 * @returns {Element|null} What the selector finds, if anything, and if it is a selector at all
 */
function find(doc, selector) {
	if (!selector) {
		return null
	}

	try {
		return doc.querySelector(selector)
	} catch {
		return null
	}
}

/**
 * @returns {Element|null} The first element on the page the Tab key stops at
 */
function firstFocusable(doc) {
	for (const element of doc.body.querySelectorAll(FOCUSABLE)) {
		if (
			!element.matches('[tabindex^="-"], :disabled') &&
			!element.closest('[hidden], [inert]') &&
			!element.closest('.crfab')
		) {
			return element
		}
	}

	return null
}

/**
 * @returns {boolean} Whether an element is a link to somewhere else on the same page
 */
function isSkipLink(element) {
	return element.tagName === 'A' && /^#./.test(element.getAttribute('href') || '')
}

/**
 * Puts a link after another, in an item of its own where the other one is in a list.
 */
function after(anchor, link, doc) {
	const parent = anchor.parentElement

	if (parent && parent.tagName === 'LI') {
		parent.after(item(link, doc))
	} else {
		anchor.after(link)
	}
}

function item(link, doc) {
	const li = doc.createElement('li')
	li.className = 'crfab-skip-item'
	li.append(link)

	return li
}
