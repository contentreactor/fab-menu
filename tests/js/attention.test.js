import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest'
import { direct, movingButtons } from '../../assets/Front/src/js/modules/attention.js'
import { initGroup } from '../../assets/Front/src/js/modules/group.js'
import { mountGroup } from './helpers.js'

/** A design: a run of a second, a rest of two, and no end to it, from the moment the group is on the screen. */
const design = (overrides = {}) => ({
	attention: {
		target: 'all',
		duration: 1000,
		pause: 2000,
		runs: 0,
		start: 'shown',
		wait: 0,
		stopOnUse: false,
		...overrides,
	},
})

const main = group => group.querySelector('.crfab-trigger')
const items = group => Array.from(group.querySelectorAll('.crfab__item .crfab-button'))
const isMoving = button => button.classList.contains('is-moving')

beforeEach(() => {
	vi.useFakeTimers()
})

afterEach(() => {
	vi.useRealTimers()
	document.body.innerHTML = ''
})

describe('movingButtons', () => {
	test('moves the main button of a menu, and none of the buttons behind it', () => {
		const group = mountGroup()

		expect(movingButtons(group, 'all')).toEqual([main(group)])
		expect(movingButtons(group, 'sequence')).toEqual([main(group)])
		expect(movingButtons(group, 'first')).toEqual([main(group)])
	})

	test('moves the buttons of a group that shows them all', () => {
		const group = mountGroup({ menu: false })

		expect(movingButtons(group, 'all')).toEqual(items(group))
		expect(movingButtons(group, 'sequence')).toEqual(items(group))
		expect(movingButtons(group)).toEqual(items(group))
	})

	test('moves the first of them only when told to', () => {
		const group = mountGroup({ menu: false })

		expect(movingButtons(group, 'first')).toEqual([items(group)[0]])
	})
})

describe('direct', () => {
	test('leaves a group without a design to the stylesheet', () => {
		const group = mountGroup()

		expect(direct(group, {})).toBeNull()
		expect(direct(group, { attention: 'bounce' })).toBeNull()
		expect(group.classList.contains('crfab--directed')).toBe(false)

		vi.advanceTimersByTime(5000)

		expect(isMoving(main(group))).toBe(false)
	})

	test('takes the effect over from the stylesheet, and starts the first run', () => {
		const group = mountGroup()

		expect(direct(group, design())).not.toBeNull()
		expect(group.classList.contains('crfab--directed')).toBe(true)

		vi.advanceTimersByTime(0)

		expect(isMoving(main(group))).toBe(true)
		expect(items(group).some(isMoving)).toBe(false)
	})

	test('runs for as long as a run takes, rests for the pause, and runs again', () => {
		const group = mountGroup()
		direct(group, design())

		vi.advanceTimersByTime(999)
		expect(isMoving(main(group))).toBe(true)

		vi.advanceTimersByTime(1)
		expect(isMoving(main(group))).toBe(false)

		vi.advanceTimersByTime(1999)
		expect(isMoving(main(group))).toBe(false)

		vi.advanceTimersByTime(1)
		expect(isMoving(main(group))).toBe(true)
	})

	test('waits before the first run for as long as it is told to', () => {
		const group = mountGroup()
		direct(group, design({ wait: 4 }))

		vi.advanceTimersByTime(3999)
		expect(isMoving(main(group))).toBe(false)

		vi.advanceTimersByTime(1)
		expect(isMoving(main(group))).toBe(true)
	})

	test('stops after the number of runs it is given', () => {
		const group = mountGroup()
		const seen = []
		direct(group, design({ runs: 2 }))

		// A look every half second, for long enough to see four runs if there were that many
		for (let time = 0; time < 12000; time += 500) {
			vi.advanceTimersByTime(time === 0 ? 0 : 500)
			seen.push(isMoving(main(group)))
		}

		// Two runs of a second each, three seconds apart
		expect(seen.filter(Boolean)).toHaveLength(4)
		expect(seen.slice(0, 2)).toEqual([true, true])
		expect(seen.slice(6, 8)).toEqual([true, true])
		expect(seen.slice(8).some(Boolean)).toBe(false)
	})

	test('moves every button of a group that shows them all at once', () => {
		const group = mountGroup({ menu: false })
		direct(group, design())

		vi.advanceTimersByTime(0)

		expect(items(group).every(isMoving)).toBe(true)
		expect(items(group).map(button => button.style.getPropertyValue('animation-delay'))).toEqual(['', ''])
	})

	test('moves the buttons one after another, and waits for the last of them', () => {
		const group = mountGroup({ menu: false })
		direct(group, design({ target: 'sequence' }))

		vi.advanceTimersByTime(0)

		// Each starts a little after the one before it, which the stylesheet reads from the button
		expect(items(group).every(isMoving)).toBe(true)
		expect(items(group).map(button => button.style.getPropertyValue('animation-delay'))).toEqual(['0ms', '400ms'])

		// The run is over when the second button is, 400 milliseconds after the first
		vi.advanceTimersByTime(1399)
		expect(items(group).every(isMoving)).toBe(true)

		vi.advanceTimersByTime(1)
		expect(items(group).some(isMoving)).toBe(false)
		expect(items(group).map(button => button.style.getPropertyValue('animation-delay'))).toEqual(['', ''])
	})

	test('moves only the first button when told to', () => {
		const group = mountGroup({ menu: false })
		direct(group, design({ target: 'first' }))

		vi.advanceTimersByTime(0)

		expect(items(group).map(isMoving)).toEqual([true, false])
	})

	test('waits for a group that isn’t on the screen yet', () => {
		const group = mountGroup({ hidden: true })
		direct(group, design({ wait: 1 }))

		vi.advanceTimersByTime(10000)
		expect(isMoving(main(group))).toBe(false)

		group.hidden = false
		group.dispatchEvent(new CustomEvent('crfab:show', { bubbles: true }))

		vi.advanceTimersByTime(999)
		expect(isMoving(main(group))).toBe(false)

		vi.advanceTimersByTime(1)
		expect(isMoving(main(group))).toBe(true)
	})

	test('comes to rest when the group leaves the screen, and starts over when it is back', () => {
		const group = mountGroup()
		direct(group, design({ runs: 1 }))

		vi.advanceTimersByTime(500)
		expect(isMoving(main(group))).toBe(true)

		group.hidden = true
		group.dispatchEvent(new CustomEvent('crfab:hide', { bubbles: true }))

		expect(isMoving(main(group))).toBe(false)

		vi.advanceTimersByTime(10000)
		expect(isMoving(main(group))).toBe(false)

		group.hidden = false
		group.dispatchEvent(new CustomEvent('crfab:show', { bubbles: true }))
		vi.advanceTimersByTime(0)

		// Its one run again: the count is of the runs since the group appeared
		expect(isMoving(main(group))).toBe(true)

		vi.advanceTimersByTime(10000)
		expect(isMoving(main(group))).toBe(false)
	})

	test('keeps the main button still while its menu is open, and moves it again once the menu is closed', () => {
		const group = mountGroup({ config: design() })
		const { menu } = initGroup(group)

		vi.advanceTimersByTime(500)
		expect(isMoving(main(group))).toBe(true)

		// The run that is under way ends there
		menu.open()
		expect(isMoving(main(group))).toBe(false)

		vi.advanceTimersByTime(20000)
		expect(isMoving(main(group))).toBe(false)

		// It looks again every pause, and the next look is half a second away
		menu.close()
		vi.advanceTimersByTime(499)
		expect(isMoving(main(group))).toBe(false)

		vi.advanceTimersByTime(1)
		expect(isMoving(main(group))).toBe(true)
	})

	test('is over once the menu has been opened, for a group told to stop when it is used', () => {
		const group = mountGroup({ config: design({ stopOnUse: true }) })
		const { menu } = initGroup(group)

		vi.advanceTimersByTime(500)
		expect(isMoving(main(group))).toBe(true)

		menu.open()
		menu.close()
		vi.advanceTimersByTime(20000)

		expect(isMoving(main(group))).toBe(false)
	})

	test('is over once a button has been pressed, for a group told to stop when it is used', () => {
		const group = mountGroup({ menu: false, config: design({ stopOnUse: true }) })
		initGroup(group)

		vi.advanceTimersByTime(500)
		expect(items(group).every(isMoving)).toBe(true)

		items(group)[1].click()

		expect(items(group).some(isMoving)).toBe(false)

		vi.advanceTimersByTime(20000)
		expect(items(group).some(isMoving)).toBe(false)
	})

	test('goes on after a button has been pressed unless told to stop', () => {
		const group = mountGroup({ menu: false, config: design() })
		initGroup(group)

		items(group)[1].click()
		vi.advanceTimersByTime(3000)

		expect(items(group).every(isMoving)).toBe(true)
	})

	test('waits for the visitor to do nothing, for a group told to', () => {
		const group = mountGroup()
		direct(group, design({ start: 'idle', wait: 5 }))

		vi.advanceTimersByTime(4000)
		expect(isMoving(main(group))).toBe(false)

		// Something done: the wait is from here
		window.dispatchEvent(new Event('pointermove'))

		vi.advanceTimersByTime(4999)
		expect(isMoving(main(group))).toBe(false)

		vi.advanceTimersByTime(1)
		expect(isMoving(main(group))).toBe(true)
	})

	test.each(['pointermove', 'pointerdown', 'keydown', 'scroll', 'touchstart'])(
		'comes to rest on a %s, and waits again',
		type => {
			const group = mountGroup()
			direct(group, design({ start: 'idle', wait: 5 }))

			vi.advanceTimersByTime(5500)
			expect(isMoving(main(group))).toBe(true)

			window.dispatchEvent(new Event(type))
			expect(isMoving(main(group))).toBe(false)

			vi.advanceTimersByTime(4999)
			expect(isMoving(main(group))).toBe(false)

			vi.advanceTimersByTime(1)
			expect(isMoving(main(group))).toBe(true)
		},
	)

	test('takes a second of nothing at least for a visitor who does nothing', () => {
		const group = mountGroup()
		direct(group, design({ start: 'idle', wait: 0 }))

		vi.advanceTimersByTime(999)
		expect(isMoving(main(group))).toBe(false)

		vi.advanceTimersByTime(1)
		expect(isMoving(main(group))).toBe(true)
	})

	test('goes by what the visitor does only when it waits for them to do nothing', () => {
		const group = mountGroup()
		direct(group, design())

		vi.advanceTimersByTime(500)
		window.dispatchEvent(new Event('pointermove'))

		expect(isMoving(main(group))).toBe(true)
	})

	test('moves nothing for visitors who asked their device for less motion', () => {
		const group = mountGroup()
		const win = { matchMedia: query => ({ matches: query === '(prefers-reduced-motion: reduce)' }) }

		expect(direct(group, design(), { win })).toBeNull()
		expect(group.classList.contains('crfab--directed')).toBe(false)
	})

	test('gives up on a group that has left the page', () => {
		const group = mountGroup()
		const setTimeout = vi.spyOn(window, 'setTimeout')
		direct(group, design())

		vi.advanceTimersByTime(1000)
		group.remove()

		const before = setTimeout.mock.calls.length
		vi.advanceTimersByTime(60000)

		// The run that was due found the group gone, and asked for nothing more
		expect(setTimeout.mock.calls.length).toBe(before)
		expect(isMoving(main(group))).toBe(false)
	})

	test('goes by a second for a run and two for the rest where it can’t read the design', () => {
		const group = mountGroup()
		direct(group, { attention: { duration: 'fast', pause: -3, runs: null, wait: 'soon' } })

		vi.advanceTimersByTime(999)
		expect(isMoving(main(group))).toBe(true)

		vi.advanceTimersByTime(1)
		expect(isMoving(main(group))).toBe(false)

		vi.advanceTimersByTime(2000)
		expect(isMoving(main(group))).toBe(true)
	})

	test('can be played and stopped by hand', () => {
		const group = mountGroup()
		const attention = direct(group, design({ wait: 30 }))

		attention.play()
		vi.advanceTimersByTime(0)
		expect(isMoving(main(group))).toBe(true)

		attention.stop()
		expect(isMoving(main(group))).toBe(false)

		vi.advanceTimersByTime(60000)
		expect(isMoving(main(group))).toBe(false)

		attention.play()
		vi.advanceTimersByTime(0)
		expect(isMoving(main(group))).toBe(true)
	})
})

describe('initGroup', () => {
	test('directs the animation of a group that has a design', () => {
		const group = mountGroup({ config: design() })

		expect(initGroup(group).attention).not.toBeNull()
		expect(group.classList.contains('crfab--directed')).toBe(true)
	})

	test('has nothing to direct for a group without one', () => {
		const group = mountGroup({ config: { trigger: 'click' } })

		expect(initGroup(group).attention).toBeNull()
		expect(group.classList.contains('crfab--directed')).toBe(false)
	})

	test('starts the animation of a group once its conditions let it onto the screen', () => {
		const group = mountGroup({ hidden: true, config: { delay: 3, ...design() } })
		initGroup(group)

		vi.advanceTimersByTime(2999)
		expect(isMoving(main(group))).toBe(false)

		vi.advanceTimersByTime(1)

		expect(group.hidden).toBe(false)
		expect(isMoving(main(group))).toBe(true)
	})
})
