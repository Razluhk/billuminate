/*!
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * The button that saves the data of the open invoice as a table (CSV).
 */

import { t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { fetchAnswer } from '../copy.js'
import { summaryPath } from '../paths.js'
import { saveTable, tableName } from '../table.js'
import { words } from './parts.js'
import { resetCopy } from './state.js'

const APP_ID = 'zirpi'

/** Methods of the viewer component. */
export const exportMethods = {
	/**
	 * Saves the data of the invoice as a table (CSV), under the same rules
	 * as the page and in the version that is shown.
	 */
	async onExport() {
		if (this.copyState === 'busy') {
			return
		}
		const run = this.startCopy()
		this.copyState = 'busy'
		try {
			const { table } = await fetchAnswer(generateUrl(summaryPath(this.fileid, this.etag)))
			if (run !== this.copyRun) {
				return
			}
			if (typeof table !== 'string' || table === '') {
				throw new Error('summary answer has no table')
			}
			saveTable(tableName([{ basename: this.basename || this.filename.split('/').pop() }], ''), table)
			resetCopy(this)
		} catch (error) {
			if (run !== this.copyRun) {
				return
			}
			this.copyState = error?.refusal === 'changed' ? 'export-changed' : error?.refusal ? 'refused' : 'export-failed'
			// eslint-disable-next-line no-console -- the browser console is where an admin looks
			console.error('zirpi: exporting the invoice failed', error)
		}
	},
}

/**
 * @param {object} view the viewer component
 * @param {function(string, object, (string|Array)): object} h the render function
 * @return {object} the button
 */
export function exportButton(view, h) {
	return h('button', {
		class: 'erechnung-viewer__export',
		attrs: { type: 'button', disabled: view.copyState === 'busy', 'aria-label': t(APP_ID, 'Export CSV'), title: t(APP_ID, 'Saves the invoice data as a table for a spreadsheet.') },
		on: { click: view.onExport },
	}, words(h, t(APP_ID, 'Export CSV'), 'CSV'))
}
