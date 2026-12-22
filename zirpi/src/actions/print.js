/*!
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * The print button.
 */

import { t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { documentPath } from '../paths.js'
import { printInvoice } from '../print.js'
import { THEME_LIGHT } from '../theme.js'
import { notice } from './parts.js'
import { resetCopy } from './state.js'

const APP_ID = 'zirpi'

/** Methods of the viewer component. */
export const printMethods = {
	/** Prints the invoice page; print always uses the light palette. */
	async onPrint() {
		if (this.printing) {
			return
		}
		resetCopy(this)
		const run = ++this.printRun
		this.printing = true
		this.printFailed = false
		this.printRefused = false
		this.printChanged = false
		try {
			await printInvoice(generateUrl(documentPath(this.fileid, THEME_LIGHT, this.showIds, undefined, this.etag)), {
				isCurrent: () => run === this.printRun,
			})
		} catch (error) {
			if (run !== this.printRun) {
				return
			}
			this.printFailed = true
			this.printChanged = error?.refusal === 'changed'
			this.printRefused = Boolean(error?.refusal) && !this.printChanged
			// eslint-disable-next-line no-console -- the browser console is where an admin looks
			console.error('zirpi: printing failed', error)
		} finally {
			if (run === this.printRun) {
				this.printing = false
			}
		}
	},
}

/**
 * @param {object} view the viewer component
 * @param {function(string, object, (string|Array)): object} h the render function
 * @return {object|null} why nothing was printed, if so
 */
export function printNotice(view, h) {
	if (!view.printFailed) {
		return null
	}
	if (view.printChanged) {
		return notice(h, t(APP_ID, 'The file has changed since it was opened. Open it again to print it.'))
	}
	return notice(h, view.printRefused ? t(APP_ID, 'This file cannot be displayed.') : t(APP_ID, 'Printing did not work. Please try again.'))
}

/**
 * @param {object} view the viewer component
 * @param {function(string, object, (string|Array)): object} h the render function
 * @return {object} the button
 */
export function printButton(view, h) {
	return h('button', {
		class: 'erechnung-viewer__print',
		attrs: { type: 'button', disabled: view.printing },
		on: { click: view.onPrint },
	// Beside the PDF, whose viewer prints too, it says what it prints.
	}, view.beside ? t(APP_ID, 'Print invoice data') : t(APP_ID, 'Print'))
}
