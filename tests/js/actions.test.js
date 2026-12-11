import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest'
import { confirm, copyText, registerAction, runAction } from '../../assets/Front/src/js/modules/actions.js'
import { mountGroup } from './helpers.js'

/** A window as a behavior sees it, with only what the test is about being real. */
function fakeWindow(overrides = {}) {
	return {
		document,
		location: { href: 'https://example.com/pricing' },
		navigator: {},
		setTimeout: window.setTimeout.bind(window),
		clearTimeout: window.clearTimeout.bind(window),
		...overrides,
	}
}

/** Lets the promises a behavior waits on settle. */
const settle = () => vi.advanceTimersByTimeAsync(0)

let group
let button

beforeEach(() => {
	vi.useFakeTimers()
	group = mountGroup()
	button = group.querySelector('[data-crfab-action="copy"]')
})

afterEach(() => {
	vi.useRealTimers()
	document.body.innerHTML = ''
	delete document.execCommand
})

describe('runAction', () => {
	test('runs the behavior of that name with what it was given', () => {
		const handler = vi.fn()
		const context = { button, group }
		registerAction('confetti', handler)

		expect(runAction('confetti', context)).toBe(true)
		expect(handler).toHaveBeenCalledWith(context)
	})

	test('says so when there is no behavior of that name', () => {
		expect(runAction('teleport', {})).toBe(false)
	})

	test('lets a site replace a built-in behavior', () => {
		const print = vi.fn()
		const replacement = vi.fn()
		const win = fakeWindow({ print })

		runAction('print', { win })
		registerAction('print', replacement)
		runAction('print', { win })

		expect(print).toHaveBeenCalledTimes(1)
		expect(replacement).toHaveBeenCalledTimes(1)

		// Put back for the tests that follow
		registerAction('print', ({ win }) => win.print())
	})
})

describe('back to top', () => {
	test('scrolls to the top, smoothly', () => {
		const scrollTo = vi.fn()

		runAction('back-to-top', { win: fakeWindow({ scrollTo, matchMedia: () => ({ matches: false }) }) })

		expect(scrollTo).toHaveBeenCalledWith({ top: 0, behavior: 'smooth' })
	})

	test('jumps instead for visitors who asked for less motion', () => {
		const scrollTo = vi.fn()

		runAction('back-to-top', { win: fakeWindow({ scrollTo, matchMedia: () => ({ matches: true }) }) })

		expect(scrollTo).toHaveBeenCalledWith({ top: 0, behavior: 'auto' })
	})
})

describe('copyText', () => {
	test('copies through the clipboard', async () => {
		const writeText = vi.fn().mockResolvedValue()

		await expect(copyText('SUMMER24', fakeWindow({ navigator: { clipboard: { writeText } } }))).resolves.toBe(true)
		expect(writeText).toHaveBeenCalledWith('SUMMER24')
	})

	test('copies the old way where there is no clipboard, as on pages without HTTPS', async () => {
		let copied = null
		document.execCommand = vi.fn(() => {
			copied = document.activeElement.value ?? document.querySelector('textarea').value

			return true
		})

		await expect(copyText('SUMMER24', fakeWindow())).resolves.toBe(true)
		expect(document.execCommand).toHaveBeenCalledWith('copy')
		expect(copied).toBe('SUMMER24')
		// What it copied from doesn't stay on the page
		expect(document.querySelector('textarea')).toBeNull()
	})

	test('copies the old way when the clipboard refuses', async () => {
		const writeText = vi.fn().mockRejectedValue(new Error('NotAllowedError'))
		document.execCommand = vi.fn(() => true)

		await expect(copyText('SUMMER24', fakeWindow({ navigator: { clipboard: { writeText } } }))).resolves.toBe(true)
		expect(document.execCommand).toHaveBeenCalled()
	})

	test('says so when nothing could be copied', async () => {
		document.execCommand = vi.fn(() => {
			throw new Error('Not supported')
		})

		await expect(copyText('SUMMER24', fakeWindow())).resolves.toBe(false)
		expect(document.querySelector('textarea')).toBeNull()
	})
})

describe('copy', () => {
	test('copies the button’s text and says so for a moment', async () => {
		const writeText = vi.fn().mockResolvedValue()
		const label = button.querySelector('.crfab-button__label')

		runAction('copy', { button, win: fakeWindow({ navigator: { clipboard: { writeText } } }) })
		await settle()

		expect(writeText).toHaveBeenCalledWith('SUMMER24')
		expect(label.textContent).toBe('Copied')
		expect(button.classList.contains('is-confirmed')).toBe(true)

		vi.advanceTimersByTime(2000)

		expect(label.textContent).toBe('Copy the code')
		expect(button.classList.contains('is-confirmed')).toBe(false)
	})

	test('copies the page’s address for a button without a text', async () => {
		const writeText = vi.fn().mockResolvedValue()
		delete button.dataset.crfabValue

		runAction('copy', { button, win: fakeWindow({ navigator: { clipboard: { writeText } } }) })
		await settle()

		expect(writeText).toHaveBeenCalledWith('https://example.com/pricing')
	})

	test('says nothing when nothing was copied', async () => {
		document.execCommand = vi.fn(() => false)

		runAction('copy', { button, win: fakeWindow() })
		await settle()

		expect(button.querySelector('.crfab-button__label').textContent).toBe('Copy the code')
	})
})

describe('confirm', () => {
	test('keeps the real label through a second press', () => {
		const label = button.querySelector('.crfab-button__label')

		confirm(button)
		vi.advanceTimersByTime(1500)
		confirm(button)
		vi.advanceTimersByTime(1500)

		// The second press started the two seconds over
		expect(label.textContent).toBe('Copied')

		vi.advanceTimersByTime(500)

		expect(label.textContent).toBe('Copy the code')
	})

	test('leaves a button alone that has nothing to say', () => {
		delete button.dataset.crfabFeedback

		confirm(button)

		expect(button.querySelector('.crfab-button__label').textContent).toBe('Copy the code')
		expect(button.classList.contains('is-confirmed')).toBe(false)
	})
})

describe('share', () => {
	test('opens the device’s share sheet where there is one', async () => {
		const share = vi.fn().mockResolvedValue()
		document.title = 'Pricing'

		runAction('share', { button, win: fakeWindow({ navigator: { share } }) })
		await settle()

		expect(share).toHaveBeenCalledWith({ title: 'Pricing', url: 'https://example.com/pricing' })
		// The sheet is its own confirmation
		expect(button.classList.contains('is-confirmed')).toBe(false)
	})

	test('takes a closed share sheet for an answer', async () => {
		const share = vi.fn().mockRejectedValue(new Error('AbortError'))
		const writeText = vi.fn()

		runAction('share', { button, win: fakeWindow({ navigator: { share, clipboard: { writeText } } }) })
		await settle()

		expect(writeText).not.toHaveBeenCalled()
	})

	test('copies the page’s address where there is no share sheet, and says so', async () => {
		const writeText = vi.fn().mockResolvedValue()
		button.dataset.crfabFeedback = 'Link copied'

		runAction('share', { button, win: fakeWindow({ navigator: { clipboard: { writeText } } }) })
		await settle()

		expect(writeText).toHaveBeenCalledWith('https://example.com/pricing')
		expect(button.querySelector('.crfab-button__label').textContent).toBe('Link copied')
	})
})
