/*!
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * The print button's notice when the server refuses the file (external
 * review 2026-12-18, P8): the existing message for a file that cannot be
 * shown, not a request to try again.
 */

import { describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => path }))
vi.mock('../../src/print.js', () => ({
	printInvoice: vi.fn().mockRejectedValue(Object.assign(new Error('invoice page refused the file: too-large'), { refusal: 'too-large' })),
}))

import component from '../../src/InvoiceViewerComponent.js'

const h = (tag, data, children) => ({ tag, data, children })

describe('print notice', () => {
	it('says that the file cannot be displayed when printing met a refusal', async () => {
		vi.spyOn(console, 'error').mockImplementation(() => {})
		const self = { printing: false, printFailed: false, printRefused: false, printChanged: false, printRun: 0, fileid: 5, showIds: false }
		await component.methods.onPrint.call(self)
		expect(self.printFailed).toBe(true)
		expect(self.printRefused).toBe(true)
		const bar = component.render.call({
			documentUrl: '/x',
			frameTitle: 't',
			canShowPdf: false,
			showIds: false,
			printing: false,
			printFailed: true,
			printRefused: true,
			onFrameLoad() {},
			onFrameError() {},
			onShowPdf() {},
			onToggleIds() {},
			onPrint() {},
		}, h).children[1].children.filter(Boolean)
		expect(bar[0].children).toBe('This file cannot be displayed.')
	})
})
