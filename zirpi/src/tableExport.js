/*!
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * The invoices among the selected files as one table, and what the reader is
 * told about it: how far it is, and what the table holds in the end.
 */

import { t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { nodeIsReachable } from './eligibility.js'
import { invoiceMime, PROBED_MIMES } from './probe.js'
import { endpointBase } from './share.js'
import { fetchTable, MAX_TABLE_IDS, saveTable, tableName } from './table.js'

const APP_ID = 'zirpi'

/** A notice that stays until it is taken away. */
const STAYS = { timeout: -1 }

/** Milliseconds for the result: three numbers take longer to read than "done". */
const RESULT = { timeout: 15000 }

/**
 * Whether a file is sent along for a table of invoices: every file that can
 * hold an invoice by its type. The server decides what it is. It leaves out
 * what is no invoice, and gives a line with the reason to a file it cannot
 * read: an empty one, one over the size limit, one shared without download.
 * Nothing of that is left out here, because nobody would be told.
 *
 * @param {object} node a Files node
 * @return {boolean} whether the file can hold an invoice by its type
 */
export function fitsTable(node) {
	return PROBED_MIMES.includes(invoiceMime(node)) && nodeIsReachable(node)
}

/**
 * Nextcloud's notices. The object of the server is used on purpose: the
 * package that replaces it would make the script of this app several times
 * as large.
 *
 * @return {object|undefined} undefined where the page has none
 */
function notices() {
	return globalThis.window?.OCP?.Toast
}

/** Milliseconds between two notices about the progress, so that each can be read. */
export const PROGRESS_MS = 3000

/**
 * Says how far a long export is. A notice cannot change its text (Nextcloud 35
 * hands out nothing but the way to close it), so a new one takes its place.
 *
 * @param {number} total how many files there are
 * @return {{show: function(number): void, end: function(): void}} what moves it on and takes it away
 */
function progress(total) {
	let notice = null
	let shownAt = 0
	const end = () => notice?.hideToast?.()
	const show = (done) => {
		if (total <= MAX_TABLE_IDS || Date.now() - shownAt < PROGRESS_MS) {
			return
		}
		end()
		shownAt = Date.now()
		notice = notices()?.info(t(APP_ID, 'Exporting invoices: {done} of {total} files', { done, total }), STAYS)
	}
	show(0)
	return { show, end }
}

/**
 * @param {{invoices: number, failed: number, skipped: number}} count what the table holds
 * @return {string} the result in a few words
 */
function resultText({ invoices, failed, skipped }) {
	return [
		t(APP_ID, 'Invoices exported: {count}', { count: invoices }),
		failed > 0 ? t(APP_ID, 'Not readable, reason in the table: {count}', { count: failed }) : '',
		skipped > 0 ? t(APP_ID, 'Files without an invoice: {count}', { count: skipped }) : '',
	].filter(Boolean).join(' · ')
}

/**
 * Saves the invoices among the given files as one table.
 *
 * @param {object[]} nodes the selected nodes
 * @return {Promise<boolean|null>} for Files: false when there is no table,
 *         null when the result has been told here, true to have Files tell it
 */
export async function exportTable(nodes) {
	const files = nodes.filter(fitsTable)
	const count = { invoices: 0, failed: 0, skipped: nodes.length - files.length }
	const bar = progress(files.length)
	let table
	try {
		table = await fetchTable(generateUrl(`${endpointBase()}/table`), files.map((node) => String(node.fileid)), {
			onPart(answer, done) {
				for (const kind of Object.keys(count)) {
					count[kind] += Number(answer[kind]) || 0
				}
				bar.show(done)
			},
		})
	} catch (error) {
		// eslint-disable-next-line no-console -- the browser console is where an admin looks
		console.error('zirpi: exporting the invoices failed', error)
		return false
	} finally {
		bar.end()
	}
	if (table === '') {
		return false
	}
	saveTable(tableName(files, t(APP_ID, 'Invoices')), table)
	const say = notices()
	if (!say) {
		return true
	}
	if (count.failed > 0) {
		say.warning(resultText(count), RESULT)
	} else {
		say.success(resultText(count), RESULT)
	}
	return null
}
