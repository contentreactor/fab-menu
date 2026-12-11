// Fields that only matter for some value of another field, e.g. the list of pages for "Only the pages listed".
// A field's container says what it depends on in `data-crfab-if`, as `name=value` or `name=value|another`, or as
// `name!=value|another` for a field that matters for every value but those.

/**
 * @param {string} condition
 * @returns {{name: string, values: string[], negated: boolean}|null} `null` for conditions that don't read as one
 */
export function parseCondition(condition) {
	const at = String(condition ?? '').lastIndexOf('=')
	const negated = at > 0 && condition[at - 1] === '!'
	const name = at > 0 ? condition.slice(0, negated ? at - 1 : at).trim() : ''

	if (!name) {
		return null
	}

	return {
		name,
		values: condition
			.slice(at + 1)
			.split('|')
			.map(value => value.trim()),
		negated,
	}
}

/**
 * @param {HTMLFormElement} form
 * @param {string} name
 * @returns {string|null} The value the form would post under a name, or `null` when it wouldn't post one
 */
export function fieldValue(form, name) {
	const fields = Array.from(form.elements).filter(field => field.name === name && !field.disabled)

	if (!fields.length) {
		return null
	}

	const choices = fields.filter(field => field.type === 'radio' || field.type === 'checkbox')

	if (choices.length) {
		const checked = choices.find(field => field.checked)

		return checked ? checked.value : null
	}

	// The last one wins, as it does on the server
	return fields[fields.length - 1].value
}

/**
 * Shows the fields under a root whose condition holds, and hides the others.
 *
 * @param {HTMLFormElement} form The form the conditions are about
 * @param {ParentNode} [root] Where to look for fields with a condition
 */
export function applyConditions(form, root = form) {
	for (const field of root.querySelectorAll('[data-crfab-if]')) {
		const condition = parseCondition(field.dataset.crfabIf)

		if (condition) {
			const listed = condition.values.includes((fieldValue(form, condition.name) ?? '').trim())

			field.classList.toggle('hidden', listed === condition.negated)
		}
	}
}
