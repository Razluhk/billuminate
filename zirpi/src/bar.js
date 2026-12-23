/*!
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * The bar below the invoice: what the last action has to say, and the buttons.
 */

import { t } from '@nextcloud/l10n'
import { copyButton, copyNotice } from './actions/copy.js'
import { exportButton, exportNotice } from './actions/export.js'
import { printButton, printNotice } from './actions/print.js'
import { transferButton } from './actions/transfer.js'

const APP_ID = 'zirpi'

/**
 * Actions below the invoice, like the buttons of a dialog: the keyboard
 * reaches them after the frame, in the order they are seen.
 *
 * @param {object} view the viewer component
 * @param {function(string, object, (string|Array)): object} h the render function
 * @return {object} the bar
 */
export function viewerBar(view, h) {
	return h('div', { class: 'erechnung-viewer__bar' }, [
		printNotice(view, h),
		copyNotice(view, h),
		exportNotice(view, h),
		view.beside
			? h('p', { class: 'erechnung-viewer__beside-note' }, t(APP_ID, 'Original PDF and invoice data, not checked against each other.'))
			: null,
		view.beside || view.canCompare
			? h('button', {
					class: 'erechnung-viewer__compare',
					attrs: { type: 'button' },
					on: { click: view.onCompare },
				}, view.beside ? t(APP_ID, 'Invoice only') : t(APP_ID, 'Compare with PDF'))
			: null,
		view.canShowPdf && !view.beside
			? h('button', {
					class: 'erechnung-viewer__pdf',
					attrs: { type: 'button' },
					on: { click: view.onShowPdf },
				}, t(APP_ID, 'Original PDF'))
			: null,
		transferButton(view, h),
		h('button', {
			class: 'erechnung-viewer__ids',
			// A name of its own; the tooltip says what it shows.
			attrs: { type: 'button', 'aria-pressed': view.showIds ? 'true' : 'false', title: t(APP_ID, 'Shows the number of the European standard beside every field.') },
			on: { click: view.onToggleIds },
		}, t(APP_ID, 'X-ray')),
		copyButton(view, h),
		exportButton(view, h),
		printButton(view, h),
	])
}

/**
 * Tells a screen reader what was copied, in a place that was there before.
 *
 * @param {object} view the viewer component
 * @param {function(string, object, (string|Array)): object} h the render function
 * @return {object} the live region
 */
export function liveRegion(view, h) {
	return h('span', { class: 'erechnung-viewer__live', attrs: { role: 'status' } }, view.copyState === 'copied' ? t(APP_ID, 'Copied') : (view.transferSaid ?? ''))
}
