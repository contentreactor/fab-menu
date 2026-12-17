import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest'
import { registerAction } from '../../assets/Front/src/js/modules/actions.js'
import { initGroup, readConfig, track } from '../../assets/Front/src/js/modules/group.js'
import { mountGroup } from './helpers.js'

beforeEach(() => {
	vi.useFakeTimers()
})

afterEach(() => {
	vi.useRealTimers()
	document.body.innerHTML = ''
	delete window.dataLayer
})

describe('readConfig', () => {
	test('reads what the markup says about the group', () => {
		const group = mountGroup({ config: { trigger: 'hover', delay: 3 } })

		expect(readConfig(group)).toEqual({ trigger: 'hover', delay: 3 })
	})

	test.each([
		['nothing', null],
		['something unreadable', '{not json'],
		['a list', '[1, 2]'],
		['a word', '"hover"'],
		['nothing at all', 'null'],
	])('takes %s for no configuration', (name, value) => {
		const group = mountGroup()

		if (value !== null) {
			group.dataset.crfabConfig = value
		}

		expect(readConfig(group)).toEqual({})
	})
})

describe('initGroup', () => {
	test('brings a menu to life and tells the stylesheet so', () => {
		const group = mountGroup()
		const instance = initGroup(group)

		expect(group.classList.contains('crfab--js')).toBe(true)
		expect(instance.menu).not.toBeNull()

		group.querySelector('.crfab-trigger').click()

		expect(instance.menu.isOpen()).toBe(true)
	})

	test('has no menu for a group that shows all its buttons', () => {
		expect(initGroup(mountGroup({ menu: false })).menu).toBeNull()
	})

	test('gives the page a way to the group from the top, where its config asks for one', () => {
		const instance = initGroup(mountGroup({ config: { skip: 'Skip to: Contact us' } }))

		expect(instance.skipLink).toBe(document.body.firstElementChild)
		expect(instance.skipLink.textContent).toBe('Skip to: Contact us')
		expect(initGroup(mountGroup({ menu: false })).skipLink).toBeNull()
	})

	test('is the same group when asked twice, with its listeners on once', () => {
		const group = mountGroup()
		const handler = vi.fn()
		registerAction('copy', handler)

		expect(initGroup(group)).toBe(initGroup(group))

		group.querySelector('[data-crfab-action="copy"]').click()

		expect(handler).toHaveBeenCalledTimes(1)
	})

	test('runs a button’s behavior in place of what the browser would do', () => {
		const group = mountGroup()
		const handler = vi.fn()
		registerAction('copy', handler)
		initGroup(group)

		const button = group.querySelector('[data-crfab-action="copy"]')
		const event = new MouseEvent('click', { bubbles: true, cancelable: true })
		button.querySelector('svg').dispatchEvent(event)

		expect(handler).toHaveBeenCalledWith(expect.objectContaining({ button, group, event }))
		expect(event.defaultPrevented).toBe(true)
	})

	test('leaves links to the browser', () => {
		const group = mountGroup()
		initGroup(group)

		const event = new MouseEvent('click', { bubbles: true, cancelable: true })
		// jsdom doesn't navigate, so the link can be clicked for real
		group.querySelector('a.crfab-button').dispatchEvent(event)

		expect(event.defaultPrevented).toBe(false)
	})

	test('leaves a button to the browser when nothing knows its behavior', () => {
		const group = mountGroup({
			buttons:
				'<li class="crfab__item"><button type="button" class="crfab-button" data-crfab-action="teleport"><span class="crfab-button__label">Go</span></button></li><li class="crfab__item"><a class="crfab-button" href="#x"><span class="crfab-button__label">X</span></a></li>',
		})
		initGroup(group)

		const event = new MouseEvent('click', { bubbles: true, cancelable: true })
		group.querySelector('[data-crfab-action="teleport"]').dispatchEvent(event)

		expect(event.defaultPrevented).toBe(false)
	})

	test('closes the menu once one of its buttons was used', () => {
		const group = mountGroup()
		const { menu } = initGroup(group)

		menu.open()
		group
			.querySelector('a.crfab-button')
			.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }))

		expect(menu.isOpen()).toBe(false)
	})

	test('announces a click on a button, but not on the main button', () => {
		const group = mountGroup()
		const clicks = []
		document.addEventListener('crfab:click', event => clicks.push(event.detail))
		initGroup(group)

		group.querySelector('.crfab-trigger').click()
		group
			.querySelector('a.crfab-button')
			.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }))

		expect(clicks).toEqual([{ group: 'abc', type: 'phone', label: 'Call us', url: 'tel:+4312345678' }])
	})

	test('pushes clicks to the data layer under the name from the settings', () => {
		const group = mountGroup({ config: { track: 'cta_click' } })
		window.dataLayer = [{ event: 'gtm.js' }]
		initGroup(group)

		group
			.querySelector('a.crfab-button')
			.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }))

		expect(window.dataLayer).toEqual([
			{ event: 'gtm.js' },
			{
				event: 'cta_click',
				fab_group: 'abc',
				fab_type: 'phone',
				fab_label: 'Call us',
				fab_url: 'tel:+4312345678',
			},
		])
	})

	test('starts a data layer where the page has none yet', () => {
		const group = mountGroup({ config: { track: 'cta_click' } })
		initGroup(group)

		group
			.querySelector('a.crfab-button')
			.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }))

		expect(window.dataLayer).toHaveLength(1)
	})

	test('keeps out of the data layer unless told to', () => {
		const group = mountGroup()
		initGroup(group)

		group
			.querySelector('a.crfab-button')
			.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }))

		expect(window.dataLayer).toBeUndefined()
	})

	test('shows a group that was waiting, once it is time', () => {
		const group = mountGroup({ hidden: true, config: { delay: 2 } })
		initGroup(group)

		expect(group.hidden).toBe(true)

		vi.advanceTimersByTime(2000)

		expect(group.hidden).toBe(false)
	})

	test('shows a group right away that waits for nothing', () => {
		const group = mountGroup({ hidden: true })
		initGroup(group)

		expect(group.hidden).toBe(false)
	})

	test('closes a menu that goes away open, so it doesn’t come back open', () => {
		const scrollTo = y => {
			Object.defineProperty(window, 'scrollY', { configurable: true, value: y })
			window.dispatchEvent(new Event('scroll'))
		}

		Object.defineProperty(document.documentElement, 'scrollHeight', { configurable: true, value: 3000 })
		Object.defineProperty(window, 'innerHeight', { configurable: true, value: 1000 })
		Object.defineProperty(window, 'scrollY', { configurable: true, value: 1500 })

		const group = mountGroup({ hidden: true, config: { scroll: 50 } })
		const { menu } = initGroup(group)

		menu.open()
		scrollTo(0)

		expect(group.hidden).toBe(true)
		expect(menu.isOpen()).toBe(false)

		scrollTo(1500)

		expect(group.hidden).toBe(false)
		expect(menu.isOpen()).toBe(false)
	})

	test('leaves a menu alone when something inside it says it was hidden', () => {
		const group = mountGroup()
		const { menu } = initGroup(group)

		menu.open()
		group.querySelector('.crfab__item').dispatchEvent(new CustomEvent('crfab:hide', { bubbles: true }))

		expect(menu.isOpen()).toBe(true)
	})
})

describe('track', () => {
	test('reports a button without a link or a label as it is', () => {
		const group = mountGroup({
			buttons: '<li class="crfab__item"><button type="button" class="crfab-button"></button></li>',
		})
		const button = group.querySelector('.crfab__item .crfab-button')
		const details = []
		button.addEventListener('crfab:click', event => details.push(event.detail))

		track(button, group, {})

		expect(details).toEqual([{ group: 'abc', type: '', label: '', url: '' }])
	})
})
