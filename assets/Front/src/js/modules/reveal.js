// Shows a group once everything it waits for has happened: a delay, a scroll distance, its weekly hours.

import { isWithinSchedule } from './schedule.js'

/**
 * How far down the page the visitor is.
 *
 * @param {Window} [win]
 * @returns {number} A percentage. 100 for pages too short to scroll, so nothing waits forever on them.
 */
export function scrollProgress(win = window) {
	const root = win.document.documentElement
	const height = Math.max(root.scrollHeight, win.document.body ? win.document.body.scrollHeight : 0)
	const scrollable = height - win.innerHeight

	if (scrollable <= 0) {
		return 100
	}

	return Math.min(100, Math.max(0, (win.scrollY / scrollable) * 100))
}

/**
 * Keeps a group's `hidden` attribute in step with its conditions.
 *
 * The delay is passed once and stays passed. The scroll distance holds for as long as the visitor is that far
 * down the page: a group goes away again above it, which is what a button back to the top is expected to do,
 * unless the group is told that once is enough. The schedule is checked again every half minute, so a page left
 * open hides its buttons at closing time and brings them back in the morning.
 *
 * @param {HTMLElement} group
 * @param {{delay?: number, scroll?: number, scrollOnce?: boolean, schedule?: object}} config
 * @param {{win?: Window, now?: () => Date}} [env] Stand-ins for the tests
 * @returns {() => void} Checks the conditions again, right away
 */
export function reveal(group, config, env = {}) {
	const win = env.win ?? window
	const now = env.now ?? (() => new Date())
	const passed = {
		delay: !config.delay,
		scroll: !config.scroll,
	}

	const update = () => {
		const visible = passed.delay && passed.scroll && isWithinSchedule(config.schedule, now())

		if (group.hidden !== visible) {
			return
		}

		group.hidden = !visible
		group.dispatchEvent(new CustomEvent(visible ? 'crfab:show' : 'crfab:hide', { bubbles: true }))
	}

	if (config.delay) {
		win.setTimeout(() => {
			passed.delay = true
			update()
		}, config.delay * 1000)
	}

	if (config.scroll) {
		const onScroll = () => {
			const reached = scrollProgress(win) >= config.scroll

			if (reached === passed.scroll) {
				return
			}

			passed.scroll = reached

			// Nothing left to watch for a group that stays once it has appeared
			if (config.scrollOnce) {
				win.removeEventListener('scroll', onScroll)
				win.removeEventListener('resize', onScroll)
			}

			update()
		}

		win.addEventListener('scroll', onScroll, { passive: true })
		win.addEventListener('resize', onScroll, { passive: true })
		onScroll()
	}

	if (config.schedule) {
		win.setInterval(update, 30000)
	}

	update()

	return update
}
