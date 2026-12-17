import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest'
import { applyConditions, fieldValue, parseCondition } from '../../assets/Cp/src/js/modules/conditions.js'
import { disclosure } from '../../assets/Cp/src/js/modules/disclosure.js'
import { foldWhileDragged } from '../../assets/Cp/src/js/modules/dragging.js'
import { debounce, isAnimationField, pinMenus, previewData, screenOf } from '../../assets/Cp/src/js/modules/preview.js'

let form

beforeEach(() => {
	document.body.innerHTML = `
		<form>
			<input type="hidden" name="action" value="fab-menu/groups/save">
			<input type="hidden" name="redirect" value="abc123">
			<input type="hidden" name="groupId" value="7">
			<input type="text" name="name" value="Contact">
			<select name="appearance[layout]">
				<option value="menu" selected>Menu</option>
				<option value="stack">Stack</option>
			</select>
			<div id="trigger-field" data-crfab-if="appearance[layout]=menu"></div>
			<select name="rules[uriMode]">
				<option value="all" selected>All</option>
				<option value="include">Include</option>
				<option value="exclude">Exclude</option>
			</select>
			<div id="uris-field" class="hidden" data-crfab-if="rules[uriMode]=include|exclude"></div>
			<input type="hidden" name="rules[scheduled]" value="">
			<input type="radio" name="appearance[triggerIcon]" value="chat">
			<input type="radio" name="appearance[triggerIcon]" value="phone" checked>
			<input type="radio" name="buttons[new1][icon]" value="">
			<input type="text" name="buttons[new1][label]" value="Call us">
			<input type="text" name="disabled-one" value="x" disabled>
			<input type="number" name="rules[scrollPercent]" value="0">
			<div id="scroll-back-field" data-crfab-if="rules[scrollPercent]!=|0"></div>
			<div id="broken" data-crfab-if="no equals sign"></div>
			<div id="unknown" data-crfab-if="nothing[here]=yes"></div>
		</form>`
	form = document.querySelector('form')
})

afterEach(() => {
	document.body.innerHTML = ''
})

describe('parseCondition', () => {
	test('reads a field name and the values it may have', () => {
		expect(parseCondition('appearance[layout]=menu')).toEqual({
			name: 'appearance[layout]',
			values: ['menu'],
			negated: false,
		})
		expect(parseCondition('rules[uriMode]=include|exclude')).toEqual({
			name: 'rules[uriMode]',
			values: ['include', 'exclude'],
			negated: false,
		})
	})

	test('allows for a blank value', () => {
		expect(parseCondition('rules[scheduled]=')).toEqual({ name: 'rules[scheduled]', values: [''], negated: false })
	})

	test('reads the values a field may not have', () => {
		expect(parseCondition('rules[scrollPercent]!=|0')).toEqual({
			name: 'rules[scrollPercent]',
			values: ['', '0'],
			negated: true,
		})
	})

	test.each(['', 'no equals sign', '=menu', '!=menu', null, undefined])('has nothing for %s', condition => {
		expect(parseCondition(condition)).toBeNull()
	})
})

describe('fieldValue', () => {
	test('reads selects, text inputs and hidden inputs', () => {
		expect(fieldValue(form, 'appearance[layout]')).toBe('menu')
		expect(fieldValue(form, 'name')).toBe('Contact')
		expect(fieldValue(form, 'rules[scheduled]')).toBe('')
	})

	test('reads the radio that is checked', () => {
		expect(fieldValue(form, 'appearance[triggerIcon]')).toBe('phone')
	})

	test('has nothing for radios of which none is checked, for disabled fields and for fields that aren’t there', () => {
		expect(fieldValue(form, 'buttons[new1][icon]')).toBeNull()
		expect(fieldValue(form, 'disabled-one')).toBeNull()
		expect(fieldValue(form, 'nothing[here]')).toBeNull()
	})
})

describe('applyConditions', () => {
	test('shows the fields whose condition holds and hides the others', () => {
		applyConditions(form)

		expect(document.querySelector('#trigger-field').classList.contains('hidden')).toBe(false)
		expect(document.querySelector('#uris-field').classList.contains('hidden')).toBe(true)

		form.elements['appearance[layout]'].value = 'stack'
		form.elements['rules[uriMode]'].value = 'exclude'
		applyConditions(form)

		expect(document.querySelector('#trigger-field').classList.contains('hidden')).toBe(true)
		expect(document.querySelector('#uris-field').classList.contains('hidden')).toBe(false)
	})

	test('shows a field for every value but the ones it is not for', () => {
		const field = document.querySelector('#scroll-back-field')

		applyConditions(form)

		expect(field.classList.contains('hidden')).toBe(true)

		form.elements['rules[scrollPercent]'].value = '25'
		applyConditions(form)

		expect(field.classList.contains('hidden')).toBe(false)

		form.elements['rules[scrollPercent]'].value = ''
		applyConditions(form)

		expect(field.classList.contains('hidden')).toBe(true)
	})

	test('hides fields that depend on a field that isn’t there, and leaves alone what it can’t read', () => {
		applyConditions(form)

		expect(document.querySelector('#unknown').classList.contains('hidden')).toBe(true)
		expect(document.querySelector('#broken').classList.contains('hidden')).toBe(false)
	})
})

describe('previewData', () => {
	test('is what the form would post, without where the form goes', () => {
		const data = previewData(form)

		expect(data.has('action')).toBe(false)
		expect(data.has('redirect')).toBe(false)
		expect(data.get('groupId')).toBe('7')
		expect(data.get('name')).toBe('Contact')
		expect(data.get('appearance[layout]')).toBe('menu')
		expect(data.get('appearance[triggerIcon]')).toBe('phone')
		expect(data.get('buttons[new1][label]')).toBe('Call us')
	})

	test('leaves the form itself as it was', () => {
		previewData(form)

		expect(form.elements.action.value).toBe('fab-menu/groups/save')
	})

	test('says which screen the preview is of, desktop unless told otherwise', () => {
		expect(previewData(form).get('previewScreen')).toBe('desktop')
		expect(previewData(form, 'mobile').get('previewScreen')).toBe('mobile')
	})
})

describe('isAnimationField', () => {
	test('knows the fields of a group’s animation', () => {
		for (const name of [
			'appearance[animation]',
			'appearance[animationDuration]',
			'appearance[animationStopOnUse]',
		]) {
			expect(isAnimationField(name)).toBe(true)
		}
	})

	test('knows the fields that aren’t', () => {
		for (const name of ['appearance[layout]', 'rules[animation]', 'animation', '', undefined]) {
			expect(isAnimationField(name)).toBe(false)
		}
	})
})

describe('screenOf', () => {
	test('knows the fields that place a group on desktop', () => {
		for (const name of [
			'appearance[position]',
			'appearance[direction]',
			'appearance[offsetX]',
			'appearance[offsetY]',
		]) {
			expect(screenOf(name)).toBe('desktop')
		}
	})

	test('knows the fields that place a group on mobile', () => {
		for (const name of [
			'appearance[mobilePosition]',
			'appearance[mobileDirection]',
			'appearance[mobileOffsetX]',
			'appearance[mobileOffsetY]',
		]) {
			expect(screenOf(name)).toBe('mobile')
		}
	})

	test('has no screen for the fields that place nothing', () => {
		for (const name of [
			'appearance[layout]',
			'appearance[mobileFollowsDesktop]',
			'rules[devices]',
			'name',
			'',
			undefined,
		]) {
			expect(screenOf(name)).toBeNull()
		}
	})
})

describe('pinMenus', () => {
	test('has every group open on click and stay open', () => {
		document.body.innerHTML = `
			<div id="stage">
				<div data-crfab="a" data-crfab-config='{"trigger":"hover","track":"cta"}'></div>
				<div data-crfab="b"></div>
				<div data-crfab="c" data-crfab-config="{broken"></div>
			</div>`

		pinMenus(document.querySelector('#stage'))

		const configs = Array.from(document.querySelectorAll('[data-crfab]')).map(group =>
			JSON.parse(group.dataset.crfabConfig),
		)

		expect(configs).toEqual([
			{ trigger: 'click', track: 'cta', sticky: true },
			{ trigger: 'click', sticky: true },
			{ trigger: 'click', sticky: true },
		])
	})

	test('leaves the skip link and the room at the bottom of the screen to the site’s pages', () => {
		document.body.innerHTML = `
			<div id="stage">
				<div data-crfab="a" data-crfab-config='{"delay":3,"skip":"Skip to: Contact us","skipTo":".skip-links","clear":true}'></div>
			</div>`

		pinMenus(document.querySelector('#stage'))

		expect(JSON.parse(document.querySelector('[data-crfab]').dataset.crfabConfig)).toEqual({
			delay: 3,
			trigger: 'click',
			sticky: true,
		})
	})
})

describe('debounce', () => {
	test('runs once things have been quiet for a while, with what it was last given', () => {
		vi.useFakeTimers()
		const fn = vi.fn()
		const debounced = debounce(fn, 300)

		debounced('a')
		vi.advanceTimersByTime(200)
		debounced('b')
		vi.advanceTimersByTime(299)

		expect(fn).not.toHaveBeenCalled()

		vi.advanceTimersByTime(1)

		expect(fn).toHaveBeenCalledTimes(1)
		expect(fn).toHaveBeenCalledWith('b')

		vi.useRealTimers()
	})
})

describe('disclosure', () => {
	let button, panel, told

	const press = (target, key) => target.dispatchEvent(new KeyboardEvent('keydown', { key, bubbles: true }))

	beforeEach(() => {
		document.body.innerHTML = `
			<input id="field" type="text">
			<button type="button" id="toggle" aria-expanded="false" aria-controls="panel">Preview</button>
			<div id="panel" hidden>
				<button type="button" id="screen">Mobile</button>
				<div id="stage">
					<div data-crfab="abc"><button type="button" id="trigger">Menu</button></div>
				</div>
			</div>`
		button = document.querySelector('#toggle')
		panel = document.querySelector('#panel')
		told = []
	})

	test('starts out put away, and says nothing about it', () => {
		const shown = disclosure(button, panel, { onToggle: open => told.push(open) })

		expect(shown.isOpen()).toBe(false)
		expect(panel.hidden).toBe(true)
		expect(button.getAttribute('aria-expanded')).toBe('false')
		expect(told).toEqual([])
	})

	test('starts out shown where it was left that way', () => {
		const shown = disclosure(button, panel, { open: true, onToggle: open => told.push(open) })

		expect(shown.isOpen()).toBe(true)
		expect(panel.hidden).toBe(false)
		expect(button.getAttribute('aria-expanded')).toBe('true')
		expect(told).toEqual([])
	})

	test('shows and hides the panel with its button, and tells each time', () => {
		const shown = disclosure(button, panel, { onToggle: open => told.push(open) })

		button.click()

		expect(shown.isOpen()).toBe(true)
		expect(panel.hidden).toBe(false)
		expect(button.getAttribute('aria-expanded')).toBe('true')

		button.click()

		expect(shown.isOpen()).toBe(false)
		expect(panel.hidden).toBe(true)
		expect(button.getAttribute('aria-expanded')).toBe('false')
		expect(told).toEqual([true, false])
	})

	test('stays as it is while the rest of the screen is used', () => {
		const shown = disclosure(button, panel)

		button.click()
		document.querySelector('#field').focus()
		document.querySelector('#field').click()
		document.body.click()
		press(document.querySelector('#field'), 'Escape')

		expect(shown.isOpen()).toBe(true)
		expect(panel.hidden).toBe(false)
	})

	test('is put away with Escape on the button or in the panel, and hands the focus back to the button', () => {
		const shown = disclosure(button, panel, { onToggle: open => told.push(open) })

		button.click()
		press(button, 'Escape')

		expect(shown.isOpen()).toBe(false)

		button.click()
		document.querySelector('#screen').focus()
		press(document.querySelector('#screen'), 'Escape')

		expect(shown.isOpen()).toBe(false)
		expect(panel.hidden).toBe(true)
		expect(document.activeElement).toBe(button)
		expect(told).toEqual([true, false, true, false])
	})

	test('leaves Escape to a group in the panel, which closes its menu with it', () => {
		const shown = disclosure(button, panel)

		button.click()
		press(document.querySelector('#trigger'), 'Escape')

		expect(shown.isOpen()).toBe(true)
	})

	test('takes no notice of other keys, or of Escape while it is put away', () => {
		const shown = disclosure(button, panel, { onToggle: open => told.push(open) })

		press(button, 'Escape')
		button.click()
		press(button, 'ArrowDown')

		expect(shown.isOpen()).toBe(true)
		expect(told).toEqual([true])
	})

	test('can be shown and hidden from the script, and tells only when something changes', () => {
		const shown = disclosure(button, panel, { onToggle: open => told.push(open) })

		shown.open()
		shown.open()
		shown.toggle()
		shown.close()
		shown.toggle()

		expect(shown.isOpen()).toBe(true)
		expect(told).toEqual([true, false, true])
	})
})

describe('foldWhileDragged', () => {
	let open, folded, calls, fold

	beforeEach(() => {
		document.body.innerHTML = `
			<div class="crfab-card" id="open"></div>
			<div class="crfab-card is-collapsed" id="folded"></div>`
		open = document.querySelector('#open')
		folded = document.querySelector('#folded')
		calls = []
		fold = foldWhileDragged((card, expanded) => {
			calls.push([card.id, expanded])
			card.classList.toggle('is-collapsed', !expanded)
		})
	})

	test('folds a button that has its fields showing, and unfolds it where it lands', () => {
		fold.start(open)

		expect(open.classList.contains('is-collapsed')).toBe(true)

		fold.stop()

		expect(open.classList.contains('is-collapsed')).toBe(false)
		expect(calls).toEqual([
			['open', false],
			['open', true],
		])
	})

	test('leaves a button that was folded already the way it was', () => {
		fold.start(folded)
		fold.stop()

		expect(folded.classList.contains('is-collapsed')).toBe(true)
		expect(calls).toEqual([])
	})

	test('unfolds once, however often it is told the drag is over', () => {
		fold.start(open)
		fold.stop()
		fold.stop()

		expect(calls).toHaveLength(2)
	})

	test('unfolds the button of a drag that never came to its end when the next one starts', () => {
		fold.start(open)
		fold.start(folded)

		expect(open.classList.contains('is-collapsed')).toBe(false)
		expect(folded.classList.contains('is-collapsed')).toBe(true)

		fold.stop()

		expect(calls).toEqual([
			['open', false],
			['open', true],
		])
	})

	test('has nothing to do when there is no button to go by', () => {
		fold.start(null)
		fold.start(undefined)
		fold.stop()

		expect(calls).toEqual([])
	})
})
