/*!
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * Asks the server for the invoice in a few lines of plain text, for the fields
 * of the transfers it asks for, and for its data as a table (CSV).
 *
 * @param {string} url the summary of the file, in the version that is shown
 * @param {object} [env] for tests
 * @param {function(string, object): Promise<Response>} [env.fetchImpl] fetch
 * @param {string} [env.token] the request token; Nextcloud keeps the current
 *        one at the head of the page
 * @return {Promise<{text: string, transfers: (Array|undefined), table: (string|undefined)}>} the answer;
 *         rejects with the property refusal when the server does not show the
 *         file, for example "changed"
 */
export async function fetchAnswer(url, { fetchImpl = globalThis.fetch, token = globalThis.document?.head?.dataset?.requesttoken ?? '' } = {}) {
	const response = await fetchImpl(url, {
		credentials: 'same-origin',
		headers: { requesttoken: token, Accept: 'application/json' },
	})
	if (!response.ok) {
		throw new Error(`summary answered ${response.status}`)
	}
	const answer = await response.json()
	if (answer?.refusal) {
		throw Object.assign(new Error(`summary refused: ${answer.refusal}`), { refusal: answer.refusal })
	}
	if (typeof answer?.text !== 'string' || answer.text === '') {
		throw new Error('summary answer has no text')
	}
	return answer
}

/**
 * The text of that answer alone, for the copy button.
 *
 * @param {string} url see fetchAnswer()
 * @param {object} [env] see fetchAnswer()
 * @return {Promise<string>} the text
 */
export async function fetchSummary(url, env) {
	return (await fetchAnswer(url, env)).text
}

/**
 * Puts a text that is still on its way onto the clipboard.
 *
 * Browsers allow that only as part of a click. Waiting for the text first
 * would lose the click (Safari refuses then, others after a while), so the
 * clipboard gets the promise of the text at once. Call this in the click
 * itself, without anything awaited before it.
 *
 * The reader may have gone on to the next invoice before the text arrives, and
 * may have copied that one. A text that is no longer wanted is not written,
 * whichever way the browser takes: it would replace the later one.
 *
 * @param {Promise<string>} text the text
 * @param {object} [env] what surrounds the copy
 * @param {function(): boolean} [env.isCurrent] whether the text is still wanted,
 *        asked right before it is handed over
 * @param {Clipboard} [env.clipboard] missing on a page without HTTPS
 * @param {typeof ClipboardItem} [env.Item] missing in older browsers
 * @return {Promise<boolean>} false when the browser did not allow it or the
 *         text is no longer wanted; rejects when there is no text
 */
export async function copyWhenReady(text, { isCurrent = () => true, clipboard = globalThis.navigator?.clipboard, Item = globalThis.ClipboardItem } = {}) {
	if (typeof clipboard?.write === 'function' && typeof Item === 'function') {
		const blob = text.then((value) => {
			if (!isCurrent()) {
				// The browser drops a write whose content fails.
				throw new Error('the text is no longer wanted')
			}
			return new Blob([value], { type: 'text/plain' })
		})
		// Whoever reads the promise reports its failure; nobody may, when the
		// browser refuses before that.
		blob.catch(() => {})
		try {
			await clipboard.write([new Item({ 'text/plain': blob })])
			return true
		} catch {
			// No text, no permission, or a browser that takes no promise here.
		}
	}
	const value = await text
	if (!isCurrent()) {
		return false
	}
	try {
		if (typeof clipboard?.writeText === 'function') {
			await clipboard.writeText(value)
			return true
		}
	} catch {
		// Refused: the reader copies by hand.
	}
	return false
}
