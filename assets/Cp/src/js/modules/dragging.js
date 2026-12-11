// FAB Menu: what dragging a button up and down its list takes, on top of what Garnish does.

/**
 * Garnish drops what is dragged where its middle is, and a button with its fields showing has its middle far
 * below the handle it is held by: dragged to the top of the list, it would stay at the bottom. So a button is
 * folded for as long as it is dragged, and unfolded where it lands.
 *
 * @param {(card: HTMLElement, expanded: boolean) => void} toggle Folds a button, or unfolds it
 * @returns {{start: (card: HTMLElement|null|undefined) => void, stop: () => void}}
 *   `start` takes the button that is about to be dragged, `stop` is for when it has been let go of
 */
export function foldWhileDragged(toggle) {
	let folded = null

	const stop = () => {
		if (folded) {
			const card = folded

			folded = null
			toggle(card, true)
		}
	}

	return {
		start(card) {
			// A drag that never got to its end mustn't leave a button folded
			stop()

			if (card && !card.classList.contains('is-collapsed')) {
				folded = card
				toggle(card, false)
			}
		},
		stop,
	}
}
