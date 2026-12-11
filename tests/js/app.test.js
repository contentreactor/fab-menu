import { afterEach, describe, expect, test, vi } from 'vitest'
import { mountGroup } from './helpers.js'

afterEach(() => {
	document.body.innerHTML = ''
	delete window.FabMenu
	vi.resetModules()
})

describe('the front end script', () => {
	test('brings the groups on the page to life as it loads', async () => {
		const group = mountGroup()

		await import('../../assets/Front/src/js/app.js')

		expect(group.classList.contains('crfab--js')).toBe(true)
		expect(window.FabMenu.get(group)).toBe(group.crfab)
		expect(window.FabMenu.get('crfab-abc')).toBe(group.crfab)
	})

	test('brings groups to life that were added to the page later', async () => {
		await import('../../assets/Front/src/js/app.js')

		const section = document.createElement('section')
		document.body.append(section)
		section.append(mountGroup())

		const groups = window.FabMenu.init(section)

		expect(groups).toHaveLength(1)
		expect(groups[0].group.classList.contains('crfab--js')).toBe(true)
	})

	test('opens and closes a group’s menu by its element or its ID', async () => {
		const group = mountGroup()

		await import('../../assets/Front/src/js/app.js')

		window.FabMenu.open('crfab-abc')
		expect(group.classList.contains('is-open')).toBe(true)

		window.FabMenu.close(group)
		expect(group.classList.contains('is-open')).toBe(false)

		window.FabMenu.toggle(group)
		expect(group.classList.contains('is-open')).toBe(true)
	})

	test('shrugs at groups it doesn’t know', async () => {
		await import('../../assets/Front/src/js/app.js')

		expect(window.FabMenu.get('nothing-here')).toBeNull()
		expect(() => window.FabMenu.open('nothing-here')).not.toThrow()
		expect(() => window.FabMenu.toggle(mountGroup({ menu: false }))).not.toThrow()
	})

	test('lets a site add a behavior of its own', async () => {
		const group = mountGroup({
			buttons:
				'<li class="crfab__item"><button type="button" class="crfab-button" data-crfab-action="open-chat"><span class="crfab-button__label">Chat</span></button></li><li class="crfab__item"><a class="crfab-button" href="#x"><span class="crfab-button__label">X</span></a></li>',
		})
		const openChat = vi.fn()

		await import('../../assets/Front/src/js/app.js')
		window.FabMenu.registerAction('open-chat', openChat)
		group.querySelector('[data-crfab-action="open-chat"]').click()

		expect(openChat).toHaveBeenCalledTimes(1)
	})
})
