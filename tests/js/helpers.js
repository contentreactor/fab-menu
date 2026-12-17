// What the tests of the front end script share: a group's markup, the way the plugin renders it.

/**
 * @param {{menu?: boolean, config?: object, hidden?: boolean, buttons?: string}} [options]
 * @returns {HTMLElement} A group, in the document
 */
export function mountGroup(options = {}) {
	const { menu = true, config = null, hidden = false } = options
	const buttons =
		options.buttons ??
		`<li class="crfab__item">
			<a class="crfab-button" href="tel:+4312345678" data-crfab-type="phone">
				<span class="crfab-button__icon"><svg></svg></span>
				<span class="crfab-button__label">Call us</span>
			</a>
		</li>
		<li class="crfab__item">
			<button type="button" class="crfab-button" data-crfab-type="copy" data-crfab-action="copy" data-crfab-value="SUMMER24" data-crfab-feedback="Copied">
				<span class="crfab-button__icon"><svg></svg></span>
				<span class="crfab-button__label">Copy the code</span>
			</button>
		</li>`

	const wrapper = document.createElement('div')
	wrapper.innerHTML = `
		<div id="crfab-abc" class="crfab crfab--bottom-right ${menu ? 'crfab--menu' : 'crfab--stack" role="group" aria-label="Contact us'}" data-crfab="abc"${hidden ? ' hidden' : ''}>
			${
				menu
					? `<button type="button" id="crfab-trigger-abc" class="crfab-button crfab-trigger" aria-expanded="false" aria-controls="crfab-items-abc">
						<span class="crfab-button__icon crfab-trigger__open"><svg></svg></span>
						<span class="crfab-button__icon crfab-trigger__close"><svg></svg></span>
						<span class="crfab-button__label">Contact us</span>
					</button>`
					: ''
			}
			<ul class="crfab__items" id="crfab-items-abc">${buttons}</ul>
		</div>`

	const group = wrapper.firstElementChild

	if (config) {
		group.dataset.crfabConfig = JSON.stringify(config)
	}

	document.body.append(group)

	return group
}

/** A pointer event of a kind, as jsdom has no PointerEvent of its own. */
export function pointer(type, pointerType) {
	const event = new Event(type)
	event.pointerType = pointerType

	return event
}
