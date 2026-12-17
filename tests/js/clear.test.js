import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest'
import { area, keepClear, updateClearance } from '../../assets/Front/src/js/modules/clear.js'
import { mountGroup } from './helpers.js'

/** A window 1280 by 800, which scrolls when asked to and paints at once */
let win

/**
 * Puts an element on the screen: jsdom has no layout of its own.
 */
function place(element, top, left, height = 56, width = 56) {
	element.getBoundingClientRect = () => ({
		top,
		left,
		bottom: top + height,
		right: left + width,
		width,
		height,
	})
}

/**
 * @returns {HTMLElement} A menu whose main button is in the bottom right corner of the screen
 */
function bottomRight() {
	const group = mountGroup()
	place(group.querySelector('.crfab-trigger'), 720, 1200)

	return group
}

/**
 * Gives an element of the page the focus, the way the Tab key would.
 */
function focus(element) {
	element.focus()
	element.dispatchEvent(new FocusEvent('focusin', { bubbles: true }))
}

function root() {
	const html = document.documentElement

	return {
		clear: html.classList.contains('crfab-clear'),
		clearance: html.style.getPropertyValue('--crfab-clearance'),
	}
}

/** How tall the page is, before any room the script gives it at its end */
let pageHeight

beforeEach(() => {
	pageHeight = 5000
	win = {
		document,
		innerHeight: 800,
		scrollY: 0,
		addEventListener: vi.fn(),
		requestAnimationFrame: callback => callback(),
		scrollBy: vi.fn(),
	}

	Object.defineProperty(document.documentElement, 'scrollHeight', {
		configurable: true,
		get: () => pageHeight + (parseFloat(document.querySelector('.crfab-spacer')?.style.height) || 0),
	})
})

afterEach(() => {
	document.body.innerHTML = ''
	document.documentElement.removeAttribute('class')
	document.documentElement.removeAttribute('style')
	delete document.documentElement.scrollHeight
})

describe('area', () => {
	test('is the main button of a closed menu, and every button of an open one or of a stack', () => {
		const menu = mountGroup()
		const [first, second] = menu.querySelectorAll('.crfab__items .crfab-button')
		place(menu.querySelector('.crfab-trigger'), 720, 1200)
		place(first, 652, 1200)
		place(second, 584, 1200)

		expect(area(menu)).toEqual({ top: 720, right: 1256, bottom: 776, left: 1200 })

		menu.classList.add('is-open')

		expect(area(menu)).toEqual({ top: 584, right: 1256, bottom: 776, left: 1200 })
	})

	test('is nothing for a group that isn’t on the screen', () => {
		const hidden = mountGroup({ hidden: true })
		place(hidden.querySelector('.crfab-trigger'), 720, 1200)

		// Which is what a group for other devices is: there, with nothing to see
		const elsewhere = mountGroup()
		place(elsewhere.querySelector('.crfab-trigger'), 0, 0, 0, 0)

		expect(area(hidden)).toBeNull()
		expect(area(elsewhere)).toBeNull()
	})
})

describe('keepClear', () => {
	test('gives the page room at the bottom of the screen for a group there', () => {
		keepClear(bottomRight(), { clear: true }, { win })

		// 800 - 720, and 16 to spare
		expect(root()).toEqual({ clear: true, clearance: '96px' })
	})

	test('keeps out of the way of the page for a group in the upper half of the screen', () => {
		const group = mountGroup()
		place(group.querySelector('.crfab-trigger'), 24, 1200)

		keepClear(group, { clear: true }, { win })

		expect(root()).toEqual({ clear: false, clearance: '' })
	})

	test('gives the room back while the group is away, and takes it again when it is back', () => {
		const group = bottomRight()
		keepClear(group, { clear: true }, { win })

		group.hidden = true
		group.dispatchEvent(new CustomEvent('crfab:hide', { bubbles: true }))

		expect(root()).toEqual({ clear: false, clearance: '' })

		group.hidden = false
		group.dispatchEvent(new CustomEvent('crfab:show', { bubbles: true }))

		expect(root()).toEqual({ clear: true, clearance: '96px' })
	})

	test('measures again when the screen changes size', () => {
		const group = bottomRight()
		keepClear(group, { clear: true }, { win })

		const [type, update] = win.addEventListener.mock.calls[0]
		win.innerHeight = 700
		place(group.querySelector('.crfab-trigger'), 620, 1200)
		update()

		expect(type).toBe('resize')
		expect(root()).toEqual({ clear: true, clearance: '96px' })
	})

	test('makes as much room as the group that needs the most', () => {
		const menu = bottomRight()
		const stack = mountGroup({ menu: false })
		const [first, second] = stack.querySelectorAll('.crfab-button')
		place(first, 652, 24)
		place(second, 720, 24)

		keepClear(menu, { clear: true }, { win })
		keepClear(stack, { clear: true }, { win })

		expect(root()).toEqual({ clear: true, clearance: '164px' })

		// And goes by what is left once one is gone
		stack.remove()
		updateClearance(win)

		expect(root()).toEqual({ clear: true, clearance: '96px' })
	})

	test('does nothing for a group that isn’t told to', () => {
		keepClear(bottomRight(), {}, { win })

		expect(root()).toEqual({ clear: false, clearance: '' })
		expect(win.addEventListener).not.toHaveBeenCalled()
	})

	test('scrolls what the Tab key moved to up from behind a group', () => {
		keepClear(bottomRight(), { clear: true }, { win })
		const link = document.createElement('a')
		link.href = '/imprint'
		document.body.prepend(link)
		place(link, 740, 1180, 20, 80)

		focus(link)

		// Its bottom 16 pixels above the group's top, on a page long enough for that
		expect(win.scrollBy).toHaveBeenCalledWith(0, 56)
		expect(document.querySelector('.crfab-spacer')).toBeNull()
	})

	test('gives the end of a page the room it lacks to scroll that far', () => {
		// 20 pixels left to scroll, and 56 needed
		pageHeight = 820
		keepClear(bottomRight(), { clear: true }, { win })
		const link = document.createElement('a')
		link.href = '/imprint'
		document.body.prepend(link)
		place(link, 740, 1180, 20, 80)

		focus(link)

		const spacer = document.querySelector('.crfab-spacer')

		expect(spacer.style.height).toBe('36px')
		expect(spacer.getAttribute('aria-hidden')).toBe('true')
		expect(document.body.lastElementChild).toBe(spacer)
		expect(win.scrollBy).toHaveBeenCalledWith(0, 56)

		// And more of it, should a later element need more
		win.scrollY = 56
		place(link, 700, 1180, 60, 80)
		focus(link)

		// Another 56, with nothing left to scroll
		expect(spacer.style.height).toBe('92px')
		expect(document.querySelectorAll('.crfab-spacer')).toHaveLength(1)
	})

	test('scrolls down rather than up where that is the shorter way that keeps it on the screen', () => {
		const group = mountGroup()
		place(group.querySelector('.crfab-trigger'), 24, 1200)
		keepClear(group, { clear: true }, { win })
		const link = document.createElement('a')
		link.href = '/'
		document.body.prepend(link)
		place(link, 30, 1180, 20, 80)

		focus(link)

		// Its top 16 pixels below the group's bottom, at 80
		expect(win.scrollBy).toHaveBeenCalledWith(0, -66)
	})

	test('leaves alone what isn’t behind a group, is in it, is too tall to get out, or came from a click', () => {
		const group = bottomRight()
		keepClear(group, { clear: true }, { win })
		const beside = document.createElement('a')
		const tall = document.createElement('textarea')
		const clicked = document.createElement('button')
		beside.href = '/'
		document.body.prepend(beside, tall, clicked)
		place(beside, 740, 1100, 20, 80)
		place(tall, 10, 1100, 780, 160)
		place(clicked, 740, 1180, 20, 80)
		clicked.matches = selector => selector !== ':focus-visible'

		for (const element of [beside, group.querySelector('.crfab-trigger'), tall, clicked]) {
			focus(element)
		}

		expect(win.scrollBy).not.toHaveBeenCalled()
	})
})
