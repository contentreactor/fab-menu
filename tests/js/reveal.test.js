import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest'
import { reveal, scrollProgress } from '../../assets/Front/src/js/modules/reveal.js'
import { mountGroup } from './helpers.js'

/** Makes the page as long as said, and scrolls it. */
function page(height, scrollY = 0) {
	Object.defineProperty(document.documentElement, 'scrollHeight', { configurable: true, value: height })
	Object.defineProperty(window, 'innerHeight', { configurable: true, value: 1000 })
	Object.defineProperty(window, 'scrollY', { configurable: true, value: scrollY })
}

function scrollTo(y) {
	Object.defineProperty(window, 'scrollY', { configurable: true, value: y })
	window.dispatchEvent(new Event('scroll'))
}

beforeEach(() => {
	vi.useFakeTimers()
	page(3000)
})

afterEach(() => {
	vi.useRealTimers()
	document.body.innerHTML = ''
})

describe('scrollProgress', () => {
	test('measures how far down the page the visitor is', () => {
		page(3000, 0)
		expect(scrollProgress()).toBe(0)

		page(3000, 500)
		expect(scrollProgress()).toBe(25)

		page(3000, 2000)
		expect(scrollProgress()).toBe(100)
	})

	test('counts a page too short to scroll as read', () => {
		page(800, 0)

		expect(scrollProgress()).toBe(100)
	})

	test('stays between nothing and everything when a browser overscrolls', () => {
		page(3000, -50)
		expect(scrollProgress()).toBe(0)

		page(3000, 2500)
		expect(scrollProgress()).toBe(100)
	})
})

describe('reveal', () => {
	test('shows a group that waits for nothing right away', () => {
		const group = mountGroup({ hidden: true })

		reveal(group, {})

		expect(group.hidden).toBe(false)
	})

	test('shows a group once its delay has passed', () => {
		const group = mountGroup({ hidden: true })
		const shown = vi.fn()
		group.addEventListener('crfab:show', shown)

		reveal(group, { delay: 5 })
		vi.advanceTimersByTime(4999)

		expect(group.hidden).toBe(true)
		expect(shown).not.toHaveBeenCalled()

		vi.advanceTimersByTime(1)

		expect(group.hidden).toBe(false)
		expect(shown).toHaveBeenCalledTimes(1)
	})

	test('shows a group while the visitor is far enough down the page, and hides it again above that', () => {
		const group = mountGroup({ hidden: true })
		const events = []
		group.addEventListener('crfab:show', () => events.push('show'))
		group.addEventListener('crfab:hide', () => events.push('hide'))

		reveal(group, { scroll: 50 })
		scrollTo(900)

		expect(group.hidden).toBe(true)

		scrollTo(1000)

		expect(group.hidden).toBe(false)

		// Further down changes nothing, and nothing is announced twice
		scrollTo(1600)

		expect(group.hidden).toBe(false)
		expect(events).toEqual(['show'])

		// Back at the top, where a button back to the top has nothing left to do
		scrollTo(0)

		expect(group.hidden).toBe(true)

		scrollTo(1200)

		expect(group.hidden).toBe(false)
		expect(events).toEqual(['show', 'hide', 'show'])
	})

	test('keeps a group that is told once is enough', () => {
		const group = mountGroup({ hidden: true })
		const removed = vi.spyOn(window, 'removeEventListener')

		reveal(group, { scroll: 50, scrollOnce: true })
		scrollTo(900)

		expect(group.hidden).toBe(true)
		expect(removed).not.toHaveBeenCalled()

		scrollTo(1000)

		expect(group.hidden).toBe(false)

		// Back at the top, it stays, and nothing is left listening for a page that has no more to say
		scrollTo(0)

		expect(group.hidden).toBe(false)
		expect(removed.mock.calls.map(call => call[0]).sort()).toEqual(['resize', 'scroll'])

		removed.mockRestore()
	})

	test('hides a group again when the page grows under the visitor', () => {
		const group = mountGroup({ hidden: true })

		page(2000, 600)
		reveal(group, { scroll: 50 })

		expect(group.hidden).toBe(false)

		// More of the page loaded, and the same spot is no longer halfway down
		page(5000, 600)
		window.dispatchEvent(new Event('resize'))

		expect(group.hidden).toBe(true)
	})

	test('shows a group right away on a page too short to scroll', () => {
		page(600)
		const group = mountGroup({ hidden: true })

		reveal(group, { scroll: 80 })

		expect(group.hidden).toBe(false)
	})

	test('shows a group right away when the page loads scrolled down already', () => {
		page(3000, 1800)
		const group = mountGroup({ hidden: true })

		reveal(group, { scroll: 50 })

		expect(group.hidden).toBe(false)
	})

	test('waits for the delay and the scroll distance both', () => {
		const group = mountGroup({ hidden: true })

		reveal(group, { delay: 2, scroll: 50 })
		scrollTo(1500)

		expect(group.hidden).toBe(true)

		vi.advanceTimersByTime(2000)

		expect(group.hidden).toBe(false)
	})

	test('doesn’t show a group whose delay runs out above its scroll distance', () => {
		const group = mountGroup({ hidden: true })

		reveal(group, { delay: 2, scroll: 50 })
		scrollTo(1500)
		scrollTo(0)
		vi.advanceTimersByTime(2000)

		expect(group.hidden).toBe(true)
	})

	test('keeps a group’s hours, also on a page left open', () => {
		const group = mountGroup({ hidden: true })
		const schedule = { days: [1], from: '09:00', to: '17:00', timeZone: 'UTC' }
		const hidden = vi.fn()
		group.addEventListener('crfab:hide', hidden)
		let now = new Date('2026-12-07T08:59:40Z')

		reveal(group, { schedule }, { now: () => now })

		expect(group.hidden).toBe(true)

		// Opening time comes around
		now = new Date('2026-12-07T09:00:10Z')
		vi.advanceTimersByTime(30000)

		expect(group.hidden).toBe(false)

		// And so does closing time
		now = new Date('2026-12-07T17:00:10Z')
		vi.advanceTimersByTime(30000)

		expect(group.hidden).toBe(true)
		expect(hidden).toHaveBeenCalledTimes(1)
	})

	test('hands back a way to check again on the spot', () => {
		const group = mountGroup({ hidden: true })
		const schedule = { days: [1], from: '09:00', to: '17:00', timeZone: 'UTC' }
		let now = new Date('2026-12-07T08:00:00Z')

		const update = reveal(group, { schedule }, { now: () => now })
		now = new Date('2026-12-07T10:00:00Z')
		update()

		expect(group.hidden).toBe(false)
	})

	test('says nothing when nothing changes', () => {
		const group = mountGroup()
		const events = vi.fn()
		group.addEventListener('crfab:show', events)
		group.addEventListener('crfab:hide', events)

		reveal(group, {})()

		expect(events).not.toHaveBeenCalled()
	})
})
