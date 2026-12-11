// Weekly hours a group is shown at, checked in the browser so they hold on pages served from a static cache.

const WEEKDAYS = { Mon: 1, Tue: 2, Wed: 3, Thu: 4, Fri: 5, Sat: 6, Sun: 7 }

const formatters = new Map()

/** One formatter per time zone, as building them is the slow part. */
function formatter(timeZone) {
	const key = timeZone || ''

	if (!formatters.has(key)) {
		const options = { weekday: 'short', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }
		let format

		try {
			format = new Intl.DateTimeFormat('en-US', timeZone ? { ...options, timeZone } : options)
		} catch {
			// A time zone the browser doesn't know: the visitor's own is the next best thing
			format = new Intl.DateTimeFormat('en-US', options)
		}

		formatters.set(key, format)
	}

	return formatters.get(key)
}

/**
 * What a moment is in a time zone.
 *
 * @param {Date} date
 * @param {string} [timeZone] An IANA name, e.g. `Europe/Vienna`. The visitor's own when left out.
 * @returns {{day: number, minutes: number}} The day of the week, 1 for Monday to 7 for Sunday, and the minutes since midnight
 */
export function zonedTime(date, timeZone) {
	const parts = {}

	for (const part of formatter(timeZone).formatToParts(date)) {
		parts[part.type] = part.value
	}

	return {
		day: WEEKDAYS[parts.weekday],
		// Some engines write midnight as 24 even when asked for h23
		minutes: (Number(parts.hour) % 24) * 60 + Number(parts.minute),
	}
}

/** `09:30` as minutes since midnight. */
export function toMinutes(time) {
	const [hours, minutes] = String(time).split(':').map(Number)

	return (hours || 0) * 60 + (minutes || 0)
}

/**
 * Whether a moment falls within a schedule.
 *
 * @param {{days: number[], from: string, to: string, timeZone?: string}|null|undefined} schedule Hours that end
 *   before they start run past midnight, and belong to the day they start on. The same time twice is the whole day.
 * @param {Date} [date]
 * @returns {boolean}
 */
export function isWithinSchedule(schedule, date = new Date()) {
	if (!schedule) {
		return true
	}

	const days = (schedule.days || []).map(Number)
	const from = toMinutes(schedule.from ?? '00:00')
	const to = toMinutes(schedule.to ?? '00:00')
	const { day, minutes } = zonedTime(date, schedule.timeZone)

	if (from === to) {
		return days.includes(day)
	}

	if (from < to) {
		return days.includes(day) && minutes >= from && minutes < to
	}

	const yesterday = day === 1 ? 7 : day - 1

	return (days.includes(day) && minutes >= from) || (days.includes(yesterday) && minutes < to)
}
