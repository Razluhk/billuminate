/*!
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * What the viewer component keeps for the actions of its bar (copy, export,
 * print, transfer), and how it lets go of it.
 */

/** @return {object} what the viewer component keeps for the panel, without a transfer */
export function noTransfers() {
	return {
		// The transfers the invoice asks for, as the server lists them.
		transfers: [],
		transferOpen: false,
		// The rows copied so far ("0-1"): the ticks stay until the panel closes.
		transferCopied: [],
		// What a screen reader is told after a copy.
		transferSaid: '',
	}
}

/** @return {object} the state of an invoice nobody has done anything with yet */
export function actionState() {
	return {
		// The print button: busy while the page is fetched, and a short
		// notice when that failed, or when the server refused the file.
		printing: false,
		printFailed: false,
		printRefused: false,
		printChanged: false,
		// Counts print requests and file changes: an answer that belongs
		// to an earlier one is dropped.
		printRun: 0,
		// The copy button: '', busy, copied, manual (the reader copies the
		// text below by hand), failed, changed or refused. copyRun works
		// like printRun.
		copyState: '',
		copyText: '',
		copyRun: 0,
		// What the text to copy by hand is, when it is not the summary.
		copyLabel: '',
		// The export button: '', busy, failed, changed or refused.
		exportState: '',
		exportRun: 0,
		// The panel that copies the fields of a transfer, and the file and
		// version the server was last asked about.
		...noTransfers(),
		transfersOf: '',
	}
}

/**
 * Drops a running copy and what the last one said.
 *
 * @param {object} view the viewer component
 */
export function resetCopy(view) {
	view.copyRun += 1
	view.copyState = ''
	view.copyText = ''
	view.copyLabel = ''
	view.transferSaid = ''
	clearTimeout(view.copyTimer)
}

/**
 * Another action starts: what the ones before it said goes, but one that is
 * still running goes on, whatever else the reader does meanwhile.
 *
 * @param {object} view the viewer component
 */
export function clearNotices(view) {
	view.printFailed = false
	if (view.copyState !== 'busy') {
		resetCopy(view)
	}
	if (view.exportState !== 'busy') {
		view.exportState = ''
	}
}

/**
 * Drops whatever runs, what it said, and the transfers: they
 * belong to the file, or the version of it, that was shown before.
 *
 * @param {object} view the viewer component
 */
export function forgetRuns(view) {
	view.printRun += 1
	view.printing = false
	view.printFailed = false
	view.printRefused = false
	view.printChanged = false
	view.exportRun += 1
	view.exportState = ''
	resetCopy(view)
	view.transfersOf = ''
	Object.assign(view, noTransfers())
}
