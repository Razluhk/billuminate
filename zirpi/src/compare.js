/*!
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

const APP_ID = 'zirpi'

/**
 * Narrower than this the PDF is too small to read beside the invoice
 * (measured: an A4 page is drawn at about 90 % of its size here).
 */
export const COMPARE_MIN_WIDTH = 1200

/** The file whose invoice view is about to open beside its PDF, by id. */
let comparing = null

/**
 * Whether the Viewer of this Nextcloud can show the PDF beside the invoice:
 * it has a PDF handler and the comparison it uses for file versions.
 *
 * @param {object} [viewer] OCA.Viewer
 * @return {boolean} whether openComparison() can work
 */
export function viewerCompares(viewer = globalThis.OCA?.Viewer) {
	return typeof viewer?.compare === 'function' && typeof viewer?.openWith === 'function'
		&& (viewer.availableHandlers ?? []).some((handler) => handler.id === 'pdf')
}

/**
 * Opens a hybrid PDF twice: the PDF itself at the left, drawn by the PDF
 * viewer app, and the invoice view at the right.
 *
 * The Viewer is made to compare two files. It shows the second one with the
 * handler of its type, and the first with the handler asked for last, which
 * openWith() sets. The comparison starts from a closed Viewer, because the
 * file that is already open would not be mounted again.
 *
 * @param {object} info the file as the Viewer lists it (fileList)
 * @param {object} [viewer] OCA.Viewer
 */
export function openComparison(info, viewer = globalThis.OCA.Viewer) {
	// The PDF viewer looks its file up in fileList, which the Viewer does not
	// hand to the second file. Without "W" it offers no tools to draw into
	// the PDF: this view only shows.
	const pdf = { ...info, permissions: String(info.permissions ?? '').replace('W', '') }
	viewer.close()
	setTimeout(() => {
		comparing = String(info.fileid)
		viewer.openWith(APP_ID, { fileInfo: info })
		viewer.compare(info, { ...pdf, fileList: [pdf] })
		// The invoice view asks within this moment. Should it never come up,
		// the next one of this file must not take itself for one beside a PDF.
		setTimeout(() => {
			comparing = null
		}, 2000)
	}, 0)
}

/**
 * Keeps the list of attachments in the PDF viewer folded. Hybrid PDFs may ask
 * for it to be open, because the invoice data is one of them; beside the
 * invoice it would cover the page the reader came for. PDF.js sends this event
 * to the page around it before it starts, so that options can be set.
 *
 * @param {CustomEvent} event "webviewerloaded", its source is the window of PDF.js
 */
export function foldPdfSidebar(event) {
	try {
		// 0 is "none"; without it the PDF decides.
		event.detail.source.PDFViewerApplicationOptions.set('sidebarViewOnLoad', 0)
	} catch {
		// Another PDF viewer, or a later PDF.js: the list stays as the PDF asks.
	}
}

/**
 * Leaves the comparison for the invoice view alone.
 *
 * @param {object} info the file as the Viewer lists it, at least its filename
 * @param {object} [viewer] OCA.Viewer
 */
export function closeComparison(info, viewer = globalThis.OCA.Viewer) {
	viewer.close()
	setTimeout(() => viewer.openWith(APP_ID, info.fileid ? { fileInfo: info } : { path: info.filename }), 0)
}

/**
 * Asked once by the invoice view when it is created.
 *
 * @param {number|string} fileId its file
 * @return {boolean} whether it stands beside the PDF
 */
export function startsBesidePdf(fileId) {
	const beside = comparing !== null && comparing === String(fileId)
	comparing = null
	return beside
}
