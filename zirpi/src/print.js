/*!
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * Sandbox of the hidden frame the invoice is printed from.
 *
 * The visible frame (IFRAME_SANDBOX) runs the page in an opaque origin, and
 * an opaque frame cannot be told to print. This second frame gets the same
 * page as srcdoc, with allow-same-origin so that the embedding page may call
 * print() on it, and allow-modals because a sandboxed document may not open
 * the print dialog otherwise. allow-scripts must never appear here: without
 * it nothing in the printed page can run, whatever it contains.
 */
export const PRINT_SANDBOX = 'allow-modals allow-same-origin'

/** The header with which the invoice page marks a refusal of the file (DocumentPages::refusal). */
export const REFUSAL_HEADER = 'X-ERechnung-Refusal'

/**
 * Fetches the invoice page and opens the browser's print dialog for it.
 *
 * @param {string} url the invoice page (the light palette, which print uses anyway)
 * @param {object} [env] for tests
 * @param {function(string, object): Promise<Response>} [env.fetchImpl] fetch
 * @param {Document} [env.doc] the document the frame goes into
 * @param {function(): boolean} [env.isCurrent] false once the reader has moved
 *        on to another file: a late answer then opens no dialog
 * @return {Promise<void>} resolves once the dialog was asked for, or dropped
 */
export async function printInvoice(url, { fetchImpl = globalThis.fetch, doc = globalThis.document, isCurrent = () => true } = {}) {
	const response = await fetchImpl(url, {
		credentials: 'same-origin',
		headers: { Accept: 'text/html' },
	})
	if (!response.ok) {
		throw new Error(`invoice page answered ${response.status}`)
	}
	// The invoice page never redirects. A redirect is the login page after the
	// session ran out, and that must not end up in the print dialog.
	if (response.redirected) {
		throw new Error('invoice page answered with a redirect')
	}
	// A file the server refuses (too large, unreadable, no invoice) comes back
	// as a regular page with HTTP 200 and this header; that page is not printed.
	const refusal = response.headers.get(REFUSAL_HEADER)
	if (refusal) {
		throw Object.assign(new Error(`invoice page refused the file: ${refusal}`), { refusal })
	}
	const html = await response.text()
	if (!isCurrent()) {
		return
	}

	const frame = doc.createElement('iframe')
	frame.setAttribute('sandbox', PRINT_SANDBOX)
	frame.setAttribute('aria-hidden', 'true')
	frame.setAttribute('tabindex', '-1')
	frame.className = 'erechnung-print-frame'
	// Out of sight but with a size: browsers print an empty page from a
	// frame that is display:none.
	frame.style.cssText = 'position:fixed;right:0;bottom:0;width:1px;height:1px;border:0;opacity:0;pointer-events:none'

	await new Promise((resolve, reject) => {
		frame.addEventListener('load', resolve, { once: true })
		frame.addEventListener('error', reject, { once: true })
		frame.srcdoc = html
		doc.body.appendChild(frame)
	})

	// Loading the frame takes a moment too: a reader who has moved on to
	// another file, or closed the viewer, meanwhile gets no dialog.
	if (!isCurrent()) {
		frame.remove()
		return
	}

	// The printed copy is the whole invoice: every folded part opens in it.
	for (const part of frame.contentDocument?.querySelectorAll('details') ?? []) {
		part.open = true
	}

	const view = frame.contentWindow
	// The frame goes once the dialog is closed; afterprint is the signal for
	// that, a later timer the fallback for browsers that do not send it.
	const remove = () => frame.remove()
	view.addEventListener('afterprint', remove, { once: true })
	setTimeout(remove, 60000)
	view.focus()
	view.print()
}
