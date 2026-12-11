// Directs the animation a group asks for attention with, where the group has a design for it: when the first
// run starts, how many there are and how long the rest between them is, and what stops it. Without a design an
// effect runs by itself, from the stylesheet, and none of this is needed.

/** What counts as the visitor doing something, for an animation that waits for them to do nothing */
const ACTIVITY = ['pointermove', 'pointerdown', 'keydown', 'scroll', 'touchstart']

/** How long after the button before it a button starts when they move one after another, as a share of a run */
const STAGGER = 0.4

/** How long until another try, for a run that fell while the menu was open and has no pause to wait out */
const RETRY = 250

/**
 * @param {*} value
 * @param {number} fallback
 * @returns {number} The value as a number that is zero or more, or the fallback where it isn't one
 */
function amount(value, fallback) {
	const number = typeof value === 'number' ? value : Number.NaN

	return Number.isFinite(number) && number >= 0 ? number : fallback
}

/**
 * @param {HTMLElement} group
 * @param {string} [target] `all`, `sequence` or `first`
 * @returns {HTMLElement[]} The buttons that move: the main button of a menu, or the buttons of a group that shows
 *   them all, which may be told to move only the first
 */
export function movingButtons(group, target) {
	const main = group.querySelector('.crfab-trigger')

	if (main) {
		return [main]
	}

	const buttons = Array.from(group.querySelectorAll('.crfab__item .crfab-button'))

	return target === 'first' ? buttons.slice(0, 1) : buttons
}

/**
 * @param {HTMLElement} group
 * @param {{attention?: {target?: string, duration?: number, pause?: number, runs?: number, start?: string,
 *   wait?: number, stopOnUse?: boolean}}} config Durations in milliseconds, the wait in seconds
 * @param {{win?: Window}} [env] Stand-ins for the tests
 * @returns {{play: () => void, stop: () => void}|null} The animation's controls. `null` for a group without a
 *   design, and for visitors who asked their device for less motion, who get none.
 */
export function direct(group, config, env = {}) {
	const win = env.win ?? window
	const design = config.attention

	if (!design || typeof design !== 'object') {
		return null
	}

	if (win.matchMedia && win.matchMedia('(prefers-reduced-motion: reduce)').matches) {
		return null
	}

	const duration = amount(design.duration, 1000)
	const pause = amount(design.pause, 2000)
	const runs = amount(design.runs, 0)
	const wait = amount(design.wait, 0) * 1000
	const idle = design.start === 'idle'
	const step = design.target === 'sequence' ? duration * STAGGER : 0

	let timer = null
	let idleTimer = null
	let moving = []
	let done = 0
	let stopped = false

	/** Puts the buttons back to rest. */
	const settle = () => {
		for (const button of moving) {
			button.classList.remove('is-moving')
			button.style.removeProperty('animation-delay')
		}

		moving = []
	}

	/** Calls off whatever was coming next. */
	const cancel = () => {
		win.clearTimeout(timer)
		timer = null
		settle()
	}

	const run = () => {
		timer = null

		// A group that is gone from the page, as the control panel's preview is with every change, is done for good
		if (!group.isConnected) {
			stopped = true
		}

		if (stopped || group.hidden) {
			return
		}

		// The main button of an open menu is the way to close it, and stays put. The run comes later.
		if (group.classList.contains('is-open')) {
			timer = win.setTimeout(run, Math.max(pause, RETRY))

			return
		}

		moving = movingButtons(group, design.target)

		moving.forEach((button, index) => {
			button.classList.remove('is-moving')
			// Reading its size has the browser let go of the run before, so that the class starts a new one
			void button.offsetWidth

			if (step) {
				button.style.setProperty('animation-delay', `${Math.round(index * step)}ms`)
			}

			button.classList.add('is-moving')
		})

		timer = win.setTimeout(
			() => {
				settle()
				done += 1
				timer = runs && done >= runs ? null : win.setTimeout(run, pause)
			},
			duration + step * Math.max(0, moving.length - 1),
		)
	}

	/** Starts the runs over: now, or after a while. */
	const begin = delay => {
		cancel()
		done = 0

		if (delay > 0) {
			timer = win.setTimeout(run, delay)
		} else {
			run()
		}
	}

	/** Waits for the visitor to do nothing for long enough. */
	const arm = () => {
		win.clearTimeout(idleTimer)
		idleTimer = win.setTimeout(() => begin(0), Math.max(wait, 1000))
	}

	const onActivity = () => {
		if (!stopped) {
			cancel()
			arm()
		}
	}

	const stop = () => {
		stopped = true
		cancel()
		win.clearTimeout(idleTimer)
	}

	const start = () => {
		if (stopped) {
			return
		}

		if (idle) {
			arm()
		} else {
			begin(wait)
		}
	}

	// From here on the effect only runs when it is asked to
	group.classList.add('crfab--directed')

	group.addEventListener('crfab:show', event => {
		if (event.target === group) {
			start()
		}
	})

	group.addEventListener('crfab:hide', event => {
		if (event.target === group) {
			cancel()
		}
	})

	// A run that is under way ends where the menu opens, as the main button changes its face
	group.addEventListener('crfab:open', () => (design.stopOnUse ? stop() : settle()))

	if (design.stopOnUse) {
		group.addEventListener('crfab:click', stop)
	}

	if (idle) {
		for (const type of ACTIVITY) {
			win.addEventListener(type, onActivity, { passive: true })
		}
	}

	if (!group.hidden) {
		start()
	}

	return {
		/** Starts the runs now, whatever the animation was waiting for, and even after it was stopped. */
		play() {
			stopped = false
			begin(0)
		},
		stop,
	}
}
