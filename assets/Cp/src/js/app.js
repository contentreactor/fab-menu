// FAB Menu: the group edit screen in the control panel. Relies on Craft's own scripts being there.

/* global Craft, Garnish, $ */

import { applyConditions, fieldValue } from './modules/conditions.js'
import { disclosure } from './modules/disclosure.js'
import { foldWhileDragged } from './modules/dragging.js'
import { debounce, isAnimationField, pinMenus, previewData, screenOf } from './modules/preview.js'

const ACTION_BUTTON_HTML = 'fab-menu/groups/button-html'
const ACTION_PREVIEW = 'fab-menu/groups/preview'
// The fields of the group that the fields of a button go by
const TRANSLATION_FIELDS = ['textTranslationMethod', 'valueTranslationMethod']
// Where the browser keeps whether the preview was left showing
const STORAGE_PREVIEW = 'fabMenu.previewShown'

/**
 * @param {HTMLFormElement} form
 * @returns {boolean} Whether the group has a place of its own on mobile, as the fields stand
 */
const hasOwnMobile = form => !fieldValue(form, 'appearance[mobileFollowsDesktop]')

class GroupEditor {
	/**
	 * @param {{list: string, empty: string, add: string, stage: string, screens?: string, previewToggle?: string, previewPanel?: string, nextKey?: number}} settings
	 *   Selectors of the screen's parts, and the number the next new button's key ends in
	 */
	constructor(settings) {
		this.list = document.querySelector(settings.list)
		this.empty = document.querySelector(settings.empty)
		this.addButton = document.querySelector(settings.add)
		this.stage = document.querySelector(settings.stage)
		this.screens = settings.screens ? document.querySelector(settings.screens) : null
		this.previewToggle = settings.previewToggle ? document.querySelector(settings.previewToggle) : null
		this.previewPanel = settings.previewPanel ? document.querySelector(settings.previewPanel) : null
		this.shown = null

		if (!this.list) {
			return
		}

		this.form = this.list.closest('form')
		this.nextKey = settings.nextKey || 1
		this.previewRequest = 0
		this.menuOpen = true
		this.screen = 'desktop'
		this.ownMobile = hasOwnMobile(this.form)
		this.schedulePreview = debounce(() => this.preview(), 300)

		this.fold = foldWhileDragged((card, expanded) => this.toggleCard(card, expanded))

		this.sort = new Garnish.DragSort($(this.cards()), {
			handle: '.crfab-card__move',
			// The handle is a button, and Garnish lets go of a drag that starts on one unless it's told not to
			ignoreHandleSelector: null,
			axis: 'y',
			onBeforeDragStart: () => this.fold.start(this.sort.$targetItem[0]),
			onReturnHelpersToDraggees: () => this.fold.stop(),
			onSortChange: () => this.changed(),
		})

		if (this.addButton) {
			this.addButton.addEventListener('click', () => this.addCard())
		}

		this.list.addEventListener('click', event => this.onListClick(event))
		this.list.addEventListener('keydown', event => this.onListKeydown(event))
		this.list.addEventListener('input', event => this.onListInput(event))
		this.list.addEventListener('change', event => this.onListChange(event))

		// Craft's own inputs, its lightswitches and color fields among them, announce their changes through jQuery
		$(this.form).on('input change', event => this.changed(event))

		if (this.stage) {
			this.initStage()
		}

		// The preview is put away behind its button, and comes back the way this browser last left it
		if (this.stage && this.previewToggle && this.previewPanel) {
			this.shown = disclosure(this.previewToggle, this.previewPanel, {
				open: Craft.getLocalStorage(STORAGE_PREVIEW, false) === true,
				onToggle: open => {
					Craft.setLocalStorage(STORAGE_PREVIEW, open)

					if (open) {
						this.preview()
					} else {
						this.clearPreview()
					}
				},
			})
		}

		if (this.screens) {
			this.screens.addEventListener('click', event => {
				const button = event.target.closest('[data-crfab-screen]')

				if (button) {
					this.showScreen(button.dataset.crfabScreen)
					this.preview()
				}
			})
		}

		applyConditions(this.form)
		this.preview()
	}

	cards() {
		return Array.from(this.list.querySelectorAll(':scope > .crfab-card'))
	}

	/**
	 * Something on the screen is no longer what it was.
	 *
	 * @param {{target?: EventTarget}} [event] What changed, where a field did
	 */
	changed(event) {
		applyConditions(this.form)

		if (this.empty) {
			this.empty.classList.toggle('hidden', this.cards().length > 0)
		}

		// The preview goes to the screen that is being worked on: mobile once the group gets a place of its own
		// there and while that place is changed, desktop for the place it has there and once mobile follows again
		const name = event && event.target ? event.target.name : ''
		const ownMobile = hasOwnMobile(this.form)
		const screen = ownMobile === this.ownMobile ? screenOf(name) : ownMobile ? 'mobile' : 'desktop'

		// And to what is being worked on: an animation is the main button's, which an open menu keeps still
		if (isAnimationField(name)) {
			this.menuOpen = false
		}

		this.ownMobile = ownMobile

		if (screen) {
			this.showScreen(screen)
		}

		this.schedulePreview()
	}

	/**
	 * @param {string} screen `desktop` or `mobile`: the screen the next preview is of
	 */
	showScreen(screen) {
		this.screen = screen === 'mobile' && this.ownMobile ? 'mobile' : 'desktop'

		if (this.screens) {
			for (const button of this.screens.querySelectorAll('[data-crfab-screen]')) {
				const active = button.dataset.crfabScreen === this.screen

				button.classList.toggle('active', active)
				button.setAttribute('aria-pressed', String(active))
			}
		}
	}

	// The list of buttons

	onListClick(event) {
		const card = event.target.closest('.crfab-card')

		if (!card) {
			return
		}

		if (event.target.closest('.crfab-card__delete')) {
			this.removeCard(card)
		} else if (event.target.closest('.crfab-card__summary')) {
			this.toggleCard(card)
		}
	}

	/** The arrow keys move a button up and down the list from its handle, for those who don't drag. */
	onListKeydown(event) {
		const handle = event.target.closest('.crfab-card__move')

		if (!handle || (event.key !== 'ArrowUp' && event.key !== 'ArrowDown')) {
			return
		}

		const card = handle.closest('.crfab-card')
		const sibling = event.key === 'ArrowUp' ? card.previousElementSibling : card.nextElementSibling

		event.preventDefault()

		if (!sibling) {
			return
		}

		if (event.key === 'ArrowUp') {
			sibling.before(card)
		} else {
			sibling.after(card)
		}

		handle.focus()
		this.changed()
	}

	onListInput(event) {
		if (event.target.matches('[data-crfab-label]')) {
			const card = event.target.closest('.crfab-card')
			const title = card.querySelector('[data-crfab-card-title]')

			title.textContent = event.target.value.trim() || title.dataset.fallback
		}
	}

	onListChange(event) {
		const card = event.target.closest('.crfab-card')

		if (!card) {
			return
		}

		if (event.target.matches('[data-crfab-type]')) {
			// Every action has its own fields, which the server knows how to draw
			this.reloadCard(card)
		} else if (event.target.matches('.crfab-icons input')) {
			const icon = event.target.closest('.crfab-icons__option').querySelector('.crfab-icons__icon')

			card.querySelector('[data-crfab-card-icon]').innerHTML = icon.innerHTML
		}
	}

	toggleCard(card, expanded = card.classList.contains('is-collapsed')) {
		card.classList.toggle('is-collapsed', !expanded)
		card.querySelector('.crfab-card__summary').setAttribute('aria-expanded', expanded ? 'true' : 'false')
	}

	removeCard(card) {
		const next = card.nextElementSibling || card.previousElementSibling

		this.sort.removeItems($(card))
		card.remove()
		this.changed()

		// Focus goes on to the next button rather than back to the top of the page
		const target = next ? next.querySelector('.crfab-card__summary') : this.addButton

		if (target) {
			target.focus()
		}
	}

	addCard() {
		const key = `new${this.nextKey++}`

		this.addButton.classList.add('loading')

		return this.fetchCard(key)
			.then(card => {
				this.list.append(card)
				this.mountCard(card)

				const first = card.querySelector('select, input:not([type="hidden"])')

				if (first) {
					first.focus()
				}
			})
			.catch(error => this.fail(error))
			.finally(() => this.addButton.classList.remove('loading'))
	}

	/** Swaps a button's fields for those of the action it has just been given, keeping what was filled in. */
	reloadCard(card) {
		const data = new FormData()
		const prefix = `buttons[${card.dataset.key}]`

		for (const [name, value] of new FormData(this.form)) {
			if (name.startsWith(prefix)) {
				data.append(name, value)
			}
		}

		card.classList.add('is-loading')

		return this.fetchCard(card.dataset.key, data)
			.then(fresh => {
				this.sort.removeItems($(card))
				card.replaceWith(fresh)
				this.mountCard(fresh)

				const type = fresh.querySelector('[data-crfab-type]')

				if (type) {
					type.focus()
				}
			})
			.catch(error => {
				card.classList.remove('is-loading')
				this.fail(error)
			})
	}

	/**
	 * @param {string} key What the button's fields are posted under
	 * @param {FormData} [data] The button's fields as they stand, for a button that is already on the screen
	 * @returns {Promise<HTMLElement>} The button's card, not yet on the screen
	 */
	fetchCard(key, data = new FormData()) {
		data.append('key', key)

		// Which of the button's fields differ by site goes by the group's translation methods, as they stand
		for (const name of TRANSLATION_FIELDS) {
			const value = fieldValue(this.form, name)

			if (value !== null) {
				data.append(name, value)
			}
		}

		return Craft.sendActionRequest('POST', ACTION_BUTTON_HTML, { data }).then(response => {
			const template = document.createElement('template')
			template.innerHTML = response.data.html.trim()

			const card = template.content.firstElementChild
			card.crfabAssets = response.data

			return card
		})
	}

	/** Brings a card that was just put on the screen to life. */
	mountCard(card) {
		const assets = card.crfabAssets || {}
		delete card.crfabAssets

		Craft.appendHeadHtml(assets.headHtml || '')
		Craft.appendBodyHtml(assets.bodyHtml || '')
		Craft.initUiElements($(card))

		this.sort.addItems($(card))
		this.changed()
	}

	fail(error) {
		const message = error && error.response && error.response.data && error.response.data.message

		Craft.cp.displayError(message || Craft.t('fab-menu', 'Couldn’t load the button’s fields.'))
	}

	// The preview

	initStage() {
		// The buttons in the preview are there to look at: none of them goes anywhere or does anything
		this.stage.addEventListener(
			'click',
			event => {
				const button = event.target.closest('.crfab-button')

				if (button && !button.classList.contains('crfab-trigger')) {
					event.preventDefault()
					event.stopPropagation()
				}
			},
			true,
		)

		// A menu that was closed stays closed when the preview is drawn again, and the other way round
		this.stage.addEventListener('crfab:open', () => (this.menuOpen = true))
		this.stage.addEventListener('crfab:close', () => (this.menuOpen = false))
	}

	preview() {
		// Nobody is looking while the preview is put away: it is drawn afresh when it is next shown
		if (!this.stage || (this.shown && !this.shown.isOpen())) {
			return
		}

		const request = ++this.previewRequest

		this.stage.classList.add('is-loading')

		Craft.sendActionRequest('POST', ACTION_PREVIEW, { data: previewData(this.form, this.screen) })
			.then(response => {
				// Only the answer to the latest question counts
				if (request === this.previewRequest) {
					this.render(response.data.html || '')
				}
			})
			.catch(() => {
				// The last preview stays up: the next change asks again
			})
			.finally(() => {
				if (request === this.previewRequest) {
					this.stage.classList.remove('is-loading')
				}
			})
	}

	/** Takes down what the preview showed, and with it whatever its group had going. */
	clearPreview() {
		// An answer that is still on its way has nowhere to go
		this.previewRequest++
		this.stage.classList.remove('is-loading')
		this.stage.innerHTML = ''
	}

	render(html) {
		const open = this.menuOpen

		this.stage.innerHTML = html

		if (!html.trim()) {
			const empty = document.createElement('p')
			empty.className = 'crfab-preview__empty'
			empty.textContent = Craft.t('fab-menu', 'Nothing to show yet. Add a button, and give it something to do.')
			this.stage.append(empty)

			return
		}

		pinMenus(this.stage)

		for (const group of window.FabMenu.init(this.stage)) {
			if (group.menu && open) {
				group.menu.open()
			}
		}

		this.menuOpen = open
	}
}

Craft.FabMenu = Craft.FabMenu || {}
Craft.FabMenu.GroupEditor = GroupEditor
