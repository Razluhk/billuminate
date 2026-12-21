/*!
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * The PDF beside the invoice: what is asked of the Viewer, and when.
 */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { closeComparison, foldPdfSidebar, openComparison, startsBesidePdf, viewerCompares } from '../../src/compare.js'
import component from '../../src/InvoiceViewerComponent.js'

const info = { fileid: 154, filename: '/a.pdf', permissions: 'RGDNVW' }

describe('PDF beside the invoice', () => {
	beforeEach(() => vi.useFakeTimers())
	afterEach(() => vi.useRealTimers())

	it('needs a PDF handler and the comparison of the Viewer', () => {
		const viewer = { compare() {}, openWith() {}, availableHandlers: [{ id: 'pdf' }] }
		expect(viewerCompares(viewer)).toBe(true)
		expect(viewerCompares({ ...viewer, availableHandlers: [{ id: 'images' }] })).toBe(false)
		expect(viewerCompares({ ...viewer, compare: undefined })).toBe(false)
		expect(viewerCompares(undefined)).toBe(false)
	})

	it('closes first, then asks for the invoice handler and the PDF as the second file', () => {
		const calls = []
		const viewer = { close: () => calls.push(['close']), openWith: (...a) => calls.push(['openWith', ...a]), compare: (...a) => calls.push(['compare', ...a]) }
		openComparison(info, viewer)
		expect(calls).toEqual([['close']])
		vi.advanceTimersByTime(0)
		expect(calls[1]).toEqual(['openWith', 'waxbill', { fileInfo: info }])
		const [, current, pdf] = calls[2]
		expect(current).toBe(info)
		// The PDF viewer finds its file only in fileList, and may not draw into it.
		expect(pdf.fileList).toHaveLength(1)
		expect(pdf.fileList[0].fileid).toBe(154)
		expect(pdf.fileList[0].permissions).not.toContain('W')
		// The invoice view of this file starts beside the PDF, once.
		expect(startsBesidePdf('154')).toBe(true)
		expect(startsBesidePdf('154')).toBe(false)
	})

	it('forgets about the comparison when the invoice view never came up', () => {
		openComparison(info, { close() {}, openWith() {}, compare() {} })
		vi.runAllTimers()
		expect(startsBesidePdf('154')).toBe(false)
	})

	it('keeps the attachment list of the PDF folded, and does not mind another viewer', () => {
		const set = vi.fn()
		foldPdfSidebar({ detail: { source: { PDFViewerApplicationOptions: { set } } } })
		expect(set).toHaveBeenCalledWith('sidebarViewOnLoad', 0)
		expect(() => foldPdfSidebar({ detail: {} })).not.toThrow()
	})

	it('goes back to the invoice alone', () => {
		const viewer = { close: vi.fn(), openWith: vi.fn() }
		closeComparison(info, viewer)
		vi.runAllTimers()
		expect(viewer.openWith).toHaveBeenCalledWith('waxbill', { fileInfo: info })
		expect(startsBesidePdf('154')).toBe(false)
	})
})

describe('the back button of the browser', () => {
	afterEach(() => vi.unstubAllGlobals())

	it('closes the Viewer once, alone, beside the PDF and after leaving that view', () => {
		const listening = new Set()
		const close = vi.fn()
		vi.stubGlobal('addEventListener', (type, fn) => type === 'popstate' && listening.add(fn))
		vi.stubGlobal('removeEventListener', (type, fn) => type === 'popstate' && listening.delete(fn))
		vi.stubGlobal('document', { addEventListener() {}, removeEventListener() {} })
		vi.stubGlobal('OCA', { Viewer: { close } })
		// The Viewer makes a new instance for each of the three.
		for (const beside of [false, true, false]) {
			const self = { documentUrl: '/x', beside, copyRun: 0, printRun: 0 }
			component.mounted.call(self)
			expect(listening.size).toBe(1)
			close.mockClear()
			listening.forEach((fn) => fn())
			expect(close).toHaveBeenCalledTimes(1)
			component.beforeDestroy.call(self)
			expect(listening.size).toBe(0)
		}
	})
})

// Review 2026-12-21: beside the PDF, whose viewer prints too, the bar names
// both sides and says what its own button prints.
describe('bar beside the PDF', () => {
	const h = (tag, data, children) => ({ tag, data, children })
	const bar = (beside) => component.render.call({
		documentUrl: '/x',
		frameTitle: 't',
		beside,
		canCompare: true,
		canShowPdf: true,
		copyState: '',
		copyText: '',
		printRun: 0,
		copyRun: 0,
		onFrameLoad() {},
		onFrameError() {},
		onCompare() {},
		onShowPdf() {},
		onToggleIds() {},
		onCopy() {},
		onPrint() {},
	}, h).children[1].children.filter(Boolean)
	const print = (beside) => bar(beside).find((c) => c.data.class === 'erechnung-viewer__print').children

	it('names the original PDF and the invoice data, and prints the invoice data', () => {
		expect(bar(true).find((c) => c.data.class === 'erechnung-viewer__beside-note').children).toBe('Original PDF and invoice data, not checked against each other.')
		expect(print(true)).toBe('Print invoice data')
	})

	// The button for the numbers of the standard has a name of its own
	// (it was "Field numbers"); the tooltip says what it shows.
	it('calls the numbers of the standard X-ray and explains them', () => {
		const ids = bar(false).find((c) => c.data.class === 'erechnung-viewer__ids')
		expect(ids.children).toBe('X-ray')
		expect(ids.data.attrs.title).toBe('Shows the number of the European standard beside every field.')
	})

	it('keeps the short word when the invoice stands alone', () => {
		expect(bar(false).some((c) => c.data.class === 'erechnung-viewer__beside-note')).toBe(false)
		expect(print(false)).toBe('Print')
	})
})
