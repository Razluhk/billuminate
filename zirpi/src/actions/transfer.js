/*!
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * The panel beside the invoice that helps to fill in a bank transfer: payee,
 * IBAN, BIC, amount and remittance information, each copied with a click. The
 * invoice page itself runs no script and cannot copy, so the panel stands
 * outside its frame. The server decides whether there is a transfer at all.
 */

import { t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { copyWhenReady, fetchAnswer } from '../copy.js'
import { summaryPath } from '../paths.js'
import { words } from './parts.js'
import { clearNotices } from './state.js'

const APP_ID = 'zirpi'
const PANEL_ID = 'erechnung-viewer-transfer'

/**
 * @param {Array} [transfers] what the server sent
 * @return {Array} the transfers whose rows all have something to copy
 */
export function usableTransfers(transfers) {
	return (Array.isArray(transfers) ? transfers : []).filter((form) => Array.isArray(form?.rows) && form.rows.length > 0
		&& form.rows.every((row) => typeof row?.copy === 'string' && row.copy !== ''))
}

/** Methods of the viewer component. */
export const transferMethods = {
	/**
	 * Asks which transfers the invoice asks for, once per file and version
	 * and after the page, which matters more. Without an answer there is
	 * no button; the page has the same values.
	 */
	async loadTransfers() {
		let path
		try {
			path = summaryPath(this.fileid, this.etag)
			if (this.transfersOf === path) {
				return
			}
			this.transfersOf = path
			const { transfers } = await fetchAnswer(generateUrl(path))
			if (this.transfersOf === path) {
				this.transfers = usableTransfers(transfers)
			}
		} catch (error) {
			// A file that cannot be shown says so on its page.
			if (!error?.refusal) {
				// The next load of the page asks again.
				if (this.transfersOf === path) {
					this.transfersOf = ''
				}
				// eslint-disable-next-line no-console -- the browser console is where an admin looks
				console.error('zirpi: asking for the transfer failed', error)
			}
		}
	},

	/** Opens or closes the panel; it starts without ticks. */
	onTransfer() {
		clearNotices(this)
		this.transferCopied = []
		this.transferOpen = !this.transferOpen
	},
}

/**
 * @param {object} view the viewer component
 * @param {number|string} i which transfer of the file
 * @return {boolean} whether every row of it is copied
 */
function allCopied(view, i) {
	return view.transfers[i].rows.every((row, j) => view.transferCopied.includes(`${i}-${j}`))
}

/**
 * Copies one row. The value is there already, so the click still counts.
 *
 * @param {object} view the viewer component
 * @param {string} key the row, "0-1"
 * @param {{label: string, copy: string}} row what the server sent for it
 */
export async function copyRow(view, key, row) {
	const run = view.startCopy()
	const copied = await copyWhenReady(Promise.resolve(row.copy), { isCurrent: () => run === view.copyRun })
	if (run !== view.copyRun) {
		return
	}
	if (!copied) {
		view.copyByHand(row.copy, row.label)
		return
	}
	view.transferCopied = [...view.transferCopied.filter((other) => other !== key), key]
	const said = `${row.label}: ${t(APP_ID, 'Copied')}`
	const form = key.split('-')[0]
	view.transferSaid = allCopied(view, form) ? `${said}. ${t(APP_ID, 'All copied')}` : said
}

/**
 * @param {object} view the viewer component
 * @param {function(string, object, (string|Array)): object} h the render function
 * @return {object|null} the button that opens the panel; none without a transfer
 */
export function transferButton(view, h) {
	if (!view.transfers?.length) {
		return null
	}
	return h('button', {
		class: 'erechnung-viewer__pay',
		attrs: {
			type: 'button',
			'aria-expanded': view.transferOpen ? 'true' : 'false',
			'aria-controls': view.transferOpen ? PANEL_ID : null,
			'aria-label': t(APP_ID, 'Fill in a transfer'),
		},
		on: { click: view.onTransfer },
	}, words(h, t(APP_ID, 'Fill in a transfer'), t(APP_ID, 'Transfer')))
}

/**
 * @param {object} view the viewer component
 * @param {function(string, object, (string|Array)): object} h the render function
 * @return {object|null} the open panel
 */
export function transferPanel(view, h) {
	if (!view.transferOpen || !view.transfers?.length) {
		return null
	}
	return h('section', { class: 'erechnung-viewer__transfer', attrs: { id: PANEL_ID, 'aria-label': t(APP_ID, 'Fill in a transfer') } }, [
		h('p', { class: 'erechnung-viewer__transfer-hint' }, t(APP_ID, 'Click a line to copy it, then paste it into your banking app.')),
		...view.transfers.map((form, i) => h('div', { key: i, class: 'erechnung-viewer__transfer-form' }, [
			// A file with one invoice needs no name for it. With several, one
			// transfer alone has to say which of them it pays.
			form.several ? h('p', { class: 'erechnung-viewer__transfer-title' }, form.title) : null,
			...form.rows.map((row, j) => {
				const key = `${i}-${j}`
				const copied = view.transferCopied.includes(key)
				return h('button', {
					key,
					class: copied ? 'erechnung-viewer__row erechnung-viewer__row--copied' : 'erechnung-viewer__row',
					attrs: { type: 'button' },
					on: { click: () => copyRow(view, key, row) },
				}, [
					h('span', { class: 'erechnung-viewer__row-label' }, row.label),
					h('span', { class: 'erechnung-viewer__row-action' }, copied ? t(APP_ID, 'Copied') : t(APP_ID, 'Copy')),
					h('span', { class: 'erechnung-viewer__row-text' }, row.text),
					row.note ? h('span', { class: 'erechnung-viewer__row-note' }, row.note) : null,
				])
			}),
			allCopied(view, i)
				? h('p', { class: 'erechnung-viewer__done' }, [
						h('span', { class: view.theme.startsWith('dark') ? 'erechnung-viewer__bird erechnung-viewer__bird--dark' : 'erechnung-viewer__bird', attrs: { 'aria-hidden': 'true' } }),
						t(APP_ID, 'All copied'),
					])
				: null,
		])),
	])
}
