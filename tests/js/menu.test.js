import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest'
import { Menu } from '../../assets/Front/src/js/modules/menu.js'
import { mountGroup, pointer } from './helpers.js'

let group
let trigger

beforeEach(() => {
	vi.useFakeTimers()
	group = mountGroup()
	trigger = group.querySelector('.crfab-trigger')
})

afterEach(() => {
	vi.useRealTimers()
	document.body.innerHTML = ''
})

describe('Menu', () => {
	test('opens and closes on its main button, and says which it is', () => {
		const menu = new Menu(group)

		trigger.click()

		expect(menu.isOpen()).toBe(true)
		expect(group.classList.contains('is-open')).toBe(true)
		expect(trigger.getAttribute('aria-expanded')).toBe('true')

		trigger.click()

		expect(menu.isOpen()).toBe(false)
		expect(trigger.getAttribute('aria-expanded')).toBe('false')
	})

	test('tells listeners when it opens and closes, once each', () => {
		const menu = new Menu(group)
		const opened = vi.fn()
		const closed = vi.fn()
		document.addEventListener('crfab:open', opened)
		document.addEventListener('crfab:close', closed)

		menu.open()
		menu.open()
		menu.close()
		menu.close()

		expect(opened).toHaveBeenCalledTimes(1)
		expect(closed).toHaveBeenCalledTimes(1)

		document.removeEventListener('crfab:open', opened)
		document.removeEventListener('crfab:close', closed)
	})

	test('closes on Escape and hands the focus back to its main button', () => {
		const menu = new Menu(group)
		const link = group.querySelector('a.crfab-button')

		menu.open()
		link.focus()
		link.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }))

		expect(menu.isOpen()).toBe(false)
		expect(document.activeElement).toBe(trigger)
	})

	test('keeps Escape to itself only while it has something to close', () => {
		new Menu(group)
		const reached = vi.fn()
		document.addEventListener('keydown', reached)

		// Closed: a dialog the group sits in still gets its Escape
		trigger.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }))

		expect(reached).toHaveBeenCalledTimes(1)

		trigger.click()
		trigger.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }))

		expect(reached).toHaveBeenCalledTimes(1)

		document.removeEventListener('keydown', reached)
	})

	test('closes when a click lands anywhere else', () => {
		const menu = new Menu(group)
		const elsewhere = document.createElement('p')
		document.body.append(elsewhere)

		menu.open()
		group.querySelector('.crfab__items').click()

		expect(menu.isOpen()).toBe(true)

		elsewhere.click()

		expect(menu.isOpen()).toBe(false)
	})

	test('closes when the focus moves on', () => {
		const menu = new Menu(group)
		const next = document.createElement('button')
		document.body.append(next)

		menu.open()
		group.dispatchEvent(new FocusEvent('focusout', { relatedTarget: group.querySelector('a.crfab-button') }))

		expect(menu.isOpen()).toBe(true)

		group.dispatchEvent(new FocusEvent('focusout', { relatedTarget: next }))

		expect(menu.isOpen()).toBe(false)
	})

	test('stays open while the window itself loses the focus', () => {
		const menu = new Menu(group)

		menu.open()
		// Switching to another window or tab: there is nothing the focus moved to
		group.dispatchEvent(new FocusEvent('focusout', { relatedTarget: null }))

		expect(menu.isOpen()).toBe(true)
	})

	test('closes when the Tab key leaves its last button, which can be for the browser itself', () => {
		const menu = new Menu(group)
		const [first, last] = group.querySelectorAll('.crfab__items .crfab-button')
		const tab = (button, shiftKey = false) =>
			button.dispatchEvent(new KeyboardEvent('keydown', { key: 'Tab', shiftKey, bubbles: true }))

		menu.open()
		tab(first)
		tab(last, true)
		trigger.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }))

		// On to the next button, back to the one before, or another key altogether
		expect(menu.isOpen()).toBe(true)

		tab(last)

		expect(menu.isOpen()).toBe(false)
		expect(trigger.getAttribute('aria-expanded')).toBe('false')
	})

	test('stays open for the Tab key while it is told to', () => {
		const menu = new Menu(group, { sticky: true })
		const buttons = group.querySelectorAll('.crfab__items .crfab-button')

		menu.open()
		buttons[buttons.length - 1].dispatchEvent(new KeyboardEvent('keydown', { key: 'Tab', bubbles: true }))

		expect(menu.isOpen()).toBe(true)
	})

	test('opens on hover for a mouse, and closes a moment after it has left', () => {
		const menu = new Menu(group, { trigger: 'hover' })

		group.dispatchEvent(pointer('pointerenter', 'mouse'))

		expect(menu.isOpen()).toBe(true)

		group.dispatchEvent(pointer('pointerleave', 'mouse'))
		vi.advanceTimersByTime(200)

		expect(menu.isOpen()).toBe(true)

		vi.advanceTimersByTime(100)

		expect(menu.isOpen()).toBe(false)
	})

	test('stays open when the mouse comes back in time', () => {
		const menu = new Menu(group, { trigger: 'hover' })

		group.dispatchEvent(pointer('pointerenter', 'mouse'))
		group.dispatchEvent(pointer('pointerleave', 'mouse'))
		vi.advanceTimersByTime(100)
		group.dispatchEvent(pointer('pointerenter', 'mouse'))
		vi.advanceTimersByTime(1000)

		expect(menu.isOpen()).toBe(true)
	})

	test('leaves touches to the tap that follows them', () => {
		const menu = new Menu(group, { trigger: 'hover' })

		// A finger enters the button right before it clicks it: opening here would have the click close it again
		group.dispatchEvent(pointer('pointerenter', 'touch'))

		expect(menu.isOpen()).toBe(false)

		trigger.click()

		expect(menu.isOpen()).toBe(true)
	})

	test('doesn’t open on hover unless told to', () => {
		const menu = new Menu(group, { trigger: 'click' })

		group.dispatchEvent(pointer('pointerenter', 'mouse'))

		expect(menu.isOpen()).toBe(false)
	})

	test('stays open through clicks elsewhere when it is pinned, as in the control panel’s preview', () => {
		const menu = new Menu(group, { sticky: true })
		const elsewhere = document.createElement('p')
		document.body.append(elsewhere)

		menu.open()
		elsewhere.click()
		group.dispatchEvent(new FocusEvent('focusout', { relatedTarget: elsewhere }))

		expect(menu.isOpen()).toBe(true)

		trigger.click()

		expect(menu.isOpen()).toBe(false)
	})

	test('does nothing for a group without a main button', () => {
		const stack = mountGroup({ menu: false })
		const menu = new Menu(stack)

		menu.open()

		expect(menu.isOpen()).toBe(false)
	})
})
