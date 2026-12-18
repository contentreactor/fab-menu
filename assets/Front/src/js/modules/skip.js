// A link at the start of the page that takes keyboard users straight to a group, which is at the very end of it.

/** What the Tab key can stop at */
const FOCUSABLE = 'a[href], button, input, select, textarea, summary, [tabindex]'

/** The group's colors and corners the link takes on, as it sits outside the group */
const LOOKS = ['--crfab-label-bg', '--crfab-label-fg', '--crfab-label-radius']

/**
 * Gives a group its skip link, where its config asks for one. It leads to the main button of a menu, or to the first
 * button of a stack. Where it goes is worked out from the page: right after the site's own skip links where the page
 * starts with some, and at the very start of the page otherwise. The links of several groups follow each other in
 * the order of the groups.
 *
 * @param {HTMLElement} group
 * @param {{skip?: string}} config What the link says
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

	place(link, doc)

	return link
}

/**
 * @param {HTMLAnchorElement} link
 * @param {Document} doc
 */
function place(link, doc) {
	const ours = doc.querySelectorAll('.crfab-skip')

	if (ours.length) {
		after(ours[ours.length - 1], link, doc)

		return
	}

	const theirs = siteSkipLinks(doc)

	if (theirs.length) {
		after(theirs[theirs.length - 1], link, doc)
	} else {
		doc.body.prepend(link)
	}
}

/**
 * The site's own skip links: the in-page links the Tab key reaches first, one after the other, as long as they sit
 * together, side by side or in one list. A page whose first stop is anything else has none.
 *
 * @returns {HTMLAnchorElement[]}
 */
function siteSkipLinks(doc) {
	const links = []

	for (const element of focusables(doc)) {
		if (!isSkipLink(element) || (links.length && home(element) !== home(links[0]))) {
			break
		}

		links.push(element)
	}

	return links
}

/**
 * @returns {Element|null} Where a skip link sits with the others: its list, where it is in one, or its parent
 */
function home(link) {
	const parent = link.parentElement

	return parent && parent.tagName === 'LI' ? parent.parentElement : parent
}

/**
 * @returns {Generator<Element>} What the Tab key stops at on the page, in the order of the markup
 */
function* focusables(doc) {
	for (const element of doc.body.querySelectorAll(FOCUSABLE)) {
		if (
			!element.matches('[tabindex^="-"], :disabled') &&
			!element.closest('[hidden], [inert]') &&
			!element.closest('.crfab')
		) {
			yield element
		}
	}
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
