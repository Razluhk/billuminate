/*!
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * The button that copies the invoice as a few lines of text, and the text to
 * copy by hand where the browser does not allow it.
 */

import { t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { copyWhenReady, fetchSummary } from '../copy.js'
import { summaryPath } from '../paths.js'
import { notice, words } from './parts.js'
import { resetCopy } from './state.js'

const APP_ID = 'zirpi'

/** How long "Copied" stays. */
const COPIED_MS = 4000

/** Methods of the viewer component. */
export const copyMethods = {
	/** @return {number} the run of a copy that starts now and ends any other */
	startCopy() {
		resetCopy(this)
		this.printFailed = false
		return this.copyRun
	},

	/**
	 * Where the browser does not allow copying: the text to select.
	 *
	 * @param {string} text what to copy
	 * @param {string} [label] what it is, when it is not the summary
	 */
	copyByHand(text, label = '') {
		this.copyText = text
		this.copyLabel = label
		this.copyState = 'manual'
		this.$nextTick?.(() => {
			const field = this.$el?.querySelector?.('.erechnung-viewer__copy-text')
			field?.focus()
			field?.select()
		})
	},

	/**
	 * Copies the invoice as a few lines of text. The server writes them,
	 * from the same data and under the same rules as the page. Nothing may
	 * be awaited before copyWhenReady(), or the click is lost.
	 */
	async onCopy() {
		if (this.copyState === 'busy') {
			return
		}
		const run = this.startCopy()
		this.copyState = 'busy'
		try {
			const text = fetchSummary(generateUrl(summaryPath(this.fileid, this.etag)))
			const copied = await copyWhenReady(text, { isCurrent: () => run === this.copyRun })
			if (run !== this.copyRun) {
				return
			}
			if (copied) {
				this.copyState = 'copied'
				this.copyTimer = setTimeout(() => resetCopy(this), COPIED_MS)
				return
			}
			this.copyByHand(await text)
		} catch (error) {
			if (run !== this.copyRun) {
				return
			}
			this.copyState = error?.refusal === 'changed' ? 'changed' : error?.refusal ? 'refused' : 'failed'
			// eslint-disable-next-line no-console -- the browser console is where an admin looks
			console.error('zirpi: copying the summary failed', error)
		}
	},
}

/**
 * Closes the text to copy by hand; the keyboard goes back to the button, or
 * to the rows of the transfer when it was one of those.
 *
 * @param {object} view the viewer component
 */
function closeManualCopy(view) {
	const button = view.copyLabel ? '.erechnung-viewer__row' : '.erechnung-viewer__copy'
	resetCopy(view)
	view.$nextTick?.(() => view.$el?.querySelector?.(button)?.focus())
}

/**
 * What the copy button has to say, if anything.
 *
 * @param {object} view the viewer component
 * @param {function(string, object, (string|Array)): object} h the render function
 * @return {object|null} a line above the buttons
 */
export function copyNotice(view, h) {
	const name = 'erechnung-viewer__bar-notice'
	switch (view.copyState) {
		case 'copied':
			// Read out by the live region below, which is there before the text is.
			return h('span', { class: `${name} ${name}--done`, attrs: { 'aria-hidden': 'true' } }, t(APP_ID, 'Copied'))
		case 'manual':
			return h('div', { class: `${name} ${name}--plain` }, [
				h('span', { attrs: { role: 'status' } }, t(APP_ID, 'The browser does not allow copying here. Copy the text yourself:')),
				h('textarea', {
					class: 'erechnung-viewer__copy-text',
					attrs: { readonly: true, rows: Math.min(6, view.copyText.split('\n').length), 'aria-label': view.copyLabel || t(APP_ID, 'Summary') },
					domProps: { value: view.copyText },
				}),
				// Large text leaves little room: the reader closes it when done.
				h('button', {
					class: 'erechnung-viewer__copy-close',
					attrs: { type: 'button' },
					on: { click: () => closeManualCopy(view) },
				}, t(APP_ID, 'Close')),
			])
		case 'changed':
			return notice(h, t(APP_ID, 'The file has changed since it was opened. Open it again to copy its summary.'))
		case 'refused':
			return notice(h, t(APP_ID, 'This file cannot be displayed.'))
		case 'failed':
			return notice(h, t(APP_ID, 'Copying did not work. Please try again.'))
		case 'export-changed':
			return notice(h, t(APP_ID, 'The file has changed since it was opened. Open it again to export its data.'))
		case 'export-failed':
			return notice(h, t(APP_ID, 'The export did not work. Please try again.'))
		default:
			return null
	}
}

/**
 * @param {object} view the viewer component
 * @param {function(string, object, (string|Array)): object} h the render function
 * @return {object} the button
 */
export function copyButton(view, h) {
	return h('button', {
		class: 'erechnung-viewer__copy',
		attrs: { type: 'button', disabled: view.copyState === 'busy', 'aria-label': t(APP_ID, 'Copy summary') },
		on: { click: view.onCopy },
	}, words(h, t(APP_ID, 'Copy summary'), t(APP_ID, 'Copy')))
}
