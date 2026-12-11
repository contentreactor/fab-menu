import { describe, expect, test } from 'vitest'
import { isWithinSchedule, toMinutes, zonedTime } from '../../assets/Front/src/js/modules/schedule.js'

// 2026-12-07 is a Monday. Vienna is an hour ahead of UTC in winter, and two in summer.
const at = iso => new Date(iso)
const officeHours = { days: [1, 2, 3, 4, 5], from: '09:00', to: '17:00', timeZone: 'Europe/Vienna' }

describe('zonedTime', () => {
	test('tells the day and the time of a moment in a time zone', () => {
		expect(zonedTime(at('2026-12-07T08:30:00Z'), 'Europe/Vienna')).toEqual({ day: 1, minutes: 9 * 60 + 30 })
		expect(zonedTime(at('2026-12-07T08:30:00Z'), 'America/New_York')).toEqual({ day: 1, minutes: 3 * 60 + 30 })
	})

	test('counts the days from Monday to Sunday', () => {
		const days = [7, 8, 9, 10, 11, 12, 13].map(
			date => zonedTime(at(`2026-12-${String(date).padStart(2, '0')}T12:00:00Z`), 'UTC').day,
		)

		expect(days).toEqual([1, 2, 3, 4, 5, 6, 7])
	})

	test('is on the next day already where the day has turned', () => {
		// Sunday evening in UTC is Monday morning in Tokyo
		expect(zonedTime(at('2026-12-06T23:30:00Z'), 'Asia/Tokyo')).toEqual({ day: 1, minutes: 8 * 60 + 30 })
		expect(zonedTime(at('2026-12-06T23:30:00Z'), 'UTC')).toEqual({ day: 7, minutes: 23 * 60 + 30 })
	})

	test('reads midnight as the start of the day', () => {
		expect(zonedTime(at('2026-12-07T00:00:00Z'), 'UTC')).toEqual({ day: 1, minutes: 0 })
	})

	test('follows daylight saving time', () => {
		expect(zonedTime(at('2026-07-06T08:30:00Z'), 'Europe/Vienna').minutes).toBe(10 * 60 + 30)
	})

	test('falls back to the visitor’s own time zone for one the browser doesn’t know', () => {
		expect(zonedTime(at('2026-12-07T08:30:00Z'), 'Mars/Olympus_Mons')).toEqual(
			zonedTime(at('2026-12-07T08:30:00Z')),
		)
	})
})

describe('toMinutes', () => {
	test.each([
		['00:00', 0],
		['09:30', 570],
		['23:59', 1439],
		['', 0],
		['nonsense', 0],
	])('reads %s as %i minutes', (time, minutes) => {
		expect(toMinutes(time)).toBe(minutes)
	})
})

describe('isWithinSchedule', () => {
	test('is always within no schedule at all', () => {
		expect(isWithinSchedule(null)).toBe(true)
		expect(isWithinSchedule(undefined)).toBe(true)
	})

	test.each([
		['before opening', '2026-12-07T07:59:00Z', false],
		['at opening', '2026-12-07T08:00:00Z', true],
		['during the day', '2026-12-07T12:00:00Z', true],
		['a minute before closing', '2026-12-07T15:59:00Z', true],
		['at closing', '2026-12-07T16:00:00Z', false],
		['on a Saturday', '2026-12-12T12:00:00Z', false],
	])('keeps office hours in the site’s time zone: %s', (name, moment, expected) => {
		expect(isWithinSchedule(officeHours, at(moment))).toBe(expected)
	})

	test('goes by the site’s hours wherever the visitor is', () => {
		// 09:30 in Vienna is half past three at night in New York, where the same office would still be closed
		expect(isWithinSchedule(officeHours, at('2026-12-07T08:30:00Z'))).toBe(true)
		expect(isWithinSchedule({ ...officeHours, timeZone: 'America/New_York' }, at('2026-12-07T08:30:00Z'))).toBe(
			false,
		)
	})

	test('runs past midnight when the hours end before they start', () => {
		const lateBar = { days: [5, 6], from: '20:00', to: '02:00', timeZone: 'UTC' }

		// Friday evening, and the small hours of Saturday that still belong to Friday's shift
		expect(isWithinSchedule(lateBar, at('2026-12-11T19:59:00Z'))).toBe(false)
		expect(isWithinSchedule(lateBar, at('2026-12-11T20:00:00Z'))).toBe(true)
		expect(isWithinSchedule(lateBar, at('2026-12-12T01:59:00Z'))).toBe(true)
		expect(isWithinSchedule(lateBar, at('2026-12-12T02:00:00Z'))).toBe(false)
		// The small hours of Sunday belong to Saturday's shift, the ones of Friday to nobody's
		expect(isWithinSchedule(lateBar, at('2026-12-13T01:00:00Z'))).toBe(true)
		expect(isWithinSchedule(lateBar, at('2026-12-11T01:00:00Z'))).toBe(false)
	})

	test('wraps from Sunday night into Monday morning', () => {
		const sundayNight = { days: [7], from: '22:00', to: '04:00', timeZone: 'UTC' }

		expect(isWithinSchedule(sundayNight, at('2026-12-07T03:00:00Z'))).toBe(true)
		expect(isWithinSchedule(sundayNight, at('2026-12-08T03:00:00Z'))).toBe(false)
	})

	test('takes the same time twice as the whole day', () => {
		const allDay = { days: [1], from: '00:00', to: '00:00', timeZone: 'UTC' }

		expect(isWithinSchedule(allDay, at('2026-12-07T00:00:00Z'))).toBe(true)
		expect(isWithinSchedule(allDay, at('2026-12-07T23:59:00Z'))).toBe(true)
		expect(isWithinSchedule(allDay, at('2026-12-08T00:00:00Z'))).toBe(false)
	})

	test('is never within a schedule without days', () => {
		expect(
			isWithinSchedule({ days: [], from: '00:00', to: '23:59', timeZone: 'UTC' }, at('2026-12-07T12:00:00Z')),
		).toBe(false)
		expect(isWithinSchedule({ from: '00:00', to: '23:59', timeZone: 'UTC' }, at('2026-12-07T12:00:00Z'))).toBe(
			false,
		)
	})

	test('takes days as the text a form may have left them as', () => {
		expect(isWithinSchedule({ ...officeHours, days: ['1'] }, at('2026-12-07T12:00:00Z'))).toBe(true)
	})
})
