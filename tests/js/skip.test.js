import { afterEach, describe, expect, test } from 'vitest'
import { skipLink } from '../../assets/Front/src/js/modules/skip.js'
import { mountGroup } from './helpers.js'

const config = { skip: 'Skip to: Contact us' }

/**
 * @param {string} html The start of a page, which the group comes after
 */
function page(html) {
	document.body.innerHTML = html
}

/**
 * @returns {string[]} The links and buttons of the page, in the order the Tab key gets to them, by their text
 */
function tabOrder() {
	return Array.from(document.body.querySelectorAll('a[href], button')).map(element =>
		(element.querySelector('.crfab-button__label') || element).textContent.trim(),
	)
}

afterEach(() => {
	document.body.innerHTML = ''
	window.location.hash = ''
})

describe('skipLink', () => {
	test('puts a link at the very start of a page that has none of its own', () => {
		page('<header><a href="/">Home</a></header><main id="main"><a href="/about">About</a></main>')
		const group = mountGroup()

		const link = skipLink(group, config)

		expect(link.outerHTML).toBe('<a class="crfab-skip" href="#crfab-trigger-abc">Skip to: Contact us</a>')
		expect(document.body.firstElementChild).toBe(link)
	})

	test('takes the focus to the main button of a menu, without changing the address', () => {
		const group = mountGroup()
		const link = skipLink(group, config)

		link.click()

		expect(document.activeElement).toBe(group.querySelector('.crfab-trigger'))
		expect(window.location.hash).toBe('')
	})

	test('takes the focus to the first button of a stack, which gets an ID for it', () => {
		const group = mountGroup({ menu: false })
		const first = group.querySelector('.crfab-button')

		const link = skipLink(group, config)
		link.click()

		expect(first.id).toBe('crfab-abc-start')
		expect(link.getAttribute('href')).toBe('#crfab-abc-start')
		expect(document.activeElement).toBe(first)
	})

	test('goes right after the site’s own skip link, where the page starts with one', () => {
		page(
			'<a class="sr-only" href="#main">Skip to content</a><header><a href="/">Home</a></header><main id="main"></main>',
		)
		const group = mountGroup()

		skipLink(group, config)

		expect(tabOrder()).toEqual([
			'Skip to content',
			'Skip to: Contact us',
			'Home',
			'Contact us',
			'Call us',
			'Copy the code',
		])
	})

	test('goes in an item of its own where the site’s skip links are a list', () => {
		page(
			'<nav><ul class="skip"><li><a href="#main">Skip to content</a></li><li><a href="#nav">Skip to navigation</a></li></ul></nav>',
		)
		const group = mountGroup()

		skipLink(group, config)

		expect(document.querySelector('.skip').innerHTML).toBe(
			'<li><a href="#main">Skip to content</a></li>' +
				'<li class="crfab-skip-item"><a class="crfab-skip" href="#crfab-trigger-abc">Skip to: Contact us</a></li>' +
				'<li><a href="#nav">Skip to navigation</a></li>',
		)
	})

	test('doesn’t take what only looks like a skip link for one', () => {
		for (const start of [
			'<a href="#">Menu</a>',
			'<button type="button">Menu</button><a href="#main">Skip to content</a>',
			'<a href="#main" tabindex="-1">Skip to content</a><a href="/">Home</a>',
			'<div hidden><a href="#main">Skip to content</a></div><a href="/">Home</a>',
		]) {
			page(start)
			const link = skipLink(mountGroup(), config)

			expect(document.body.firstElementChild).toBe(link)
		}
	})

	test('goes at the end of the list of skip links the settings name', () => {
		page(
			'<div class="skip-links"><ul><li><a href="#main">Skip to content</a></li></ul></div><a href="#main">Other</a>',
		)
		const group = mountGroup()

		skipLink(group, { ...config, skipTo: '.skip-links ul' })

		expect(document.querySelector('.skip-links ul').lastElementChild.outerHTML).toBe(
			'<li class="crfab-skip-item"><a class="crfab-skip" href="#crfab-trigger-abc">Skip to: Contact us</a></li>',
		)
	})

	test('goes in a container the settings name that isn’t a list as it is', () => {
		page('<div class="skip-links"><a href="#main">Skip to content</a></div>')
		const group = mountGroup()

		const link = skipLink(group, { ...config, skipTo: '.skip-links' })

		expect(document.querySelector('.skip-links').lastElementChild).toBe(link)
	})

	test('finds its own way where the settings name nothing on the page, or nothing a selector could', () => {
		for (const skipTo of ['.not-on-this-page', '<nope>']) {
			page('<a href="#main">Skip to content</a>')
			skipLink(mountGroup(), { ...config, skipTo })

			expect(tabOrder().slice(0, 2)).toEqual(['Skip to content', 'Skip to: Contact us'])
		}
	})

	test('keeps the links of several groups in the order of the groups', () => {
		page('<a href="#main">Skip to content</a><main id="main"></main>')
		const first = mountGroup()
		const second = mountGroup()
		second.id = 'crfab-def'
		second.querySelector('.crfab-trigger').id = 'crfab-trigger-def'

		skipLink(first, config)
		skipLink(second, { skip: 'Skip to: Page tools' })

		expect(tabOrder().slice(0, 3)).toEqual(['Skip to content', 'Skip to: Contact us', 'Skip to: Page tools'])
	})

	test('is there while its group is, and away while it is', () => {
		const group = mountGroup({ hidden: true })
		const link = skipLink(group, config)

		expect(link.hidden).toBe(true)

		group.hidden = false
		group.dispatchEvent(new CustomEvent('crfab:show', { bubbles: true }))

		expect(link.hidden).toBe(false)

		// A button's own events don't count
		group.querySelector('.crfab__item').dispatchEvent(new CustomEvent('crfab:hide', { bubbles: true }))

		expect(link.hidden).toBe(false)

		group.dispatchEvent(new CustomEvent('crfab:hide', { bubbles: true }))

		expect(link.hidden).toBe(true)
	})

	test('is for the devices its group is for, in the colors of its labels', () => {
		const group = mountGroup()
		group.classList.add('crfab--mobile-only')
		group.style.setProperty('--crfab-label-bg', '#128c7e')
		group.style.setProperty('--crfab-label-radius', '0')

		const link = skipLink(group, config)

		expect(link.className).toBe('crfab-skip crfab--mobile-only')
		expect(link.getAttribute('style')).toBe('--crfab-label-bg: #128c7e; --crfab-label-radius: 0;')
	})

	test('takes the place of the link a group had before it was brought to life again', () => {
		page('<ul class="skip"><li><a href="#main">Skip to content</a></li></ul>')
		const old = mountGroup()
		skipLink(old, config)
		old.remove()

		const group = mountGroup()
		const link = skipLink(group, config)

		expect(document.querySelectorAll('.crfab-skip')).toHaveLength(1)
		expect(document.querySelectorAll('.crfab-skip-item')).toHaveLength(1)

		link.click()

		expect(document.activeElement).toBe(group.querySelector('.crfab-trigger'))
	})

	test('stays away from a group that asks for none', () => {
		const group = mountGroup()

		expect(skipLink(group, {})).toBeNull()
		expect(document.querySelector('.crfab-skip')).toBeNull()
	})
})
