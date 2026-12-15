/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * The Viewer component, exercised without Vue: its options object is plain
 * data and functions, and render(h) gets a recording stand in for h.
 */

import { describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => path }))

import component, { IFRAME_SANDBOX } from '../../src/InvoiceViewerComponent.js'

const h = (tag, data, children) => ({ tag, data, children })

const rendered = (self) => component.render.call(self, h)

describe('InvoiceViewerComponent', () => {
	it('shows the file name as plain text in the frame title, not as HTML entities', () => {
		const title = component.computed.frameTitle.call({ basename: 'Müller & Söhne\'s <Rechnung>.pdf', filename: '' })
		expect(title).toBe('E-invoice Müller & Söhne\'s <Rechnung>.pdf')
	})

	it('renders one frame that the focus trap and the keyboard can reach, with an empty sandbox', () => {
		const tree = rendered({ documentUrl: '/apps/filestead_invoices/document/5?theme=light', frameTitle: 'E-invoice x', onFrameLoad() {}, onFrameError() {} })
		const frame = tree.children[0]
		expect(frame.tag).toBe('iframe')
		expect(frame.data.attrs.tabindex).toBe('0')
		expect(frame.data.attrs.sandbox).toBe(IFRAME_SANDBOX)
		expect(frame.data.attrs.sandbox).toBe('')
	})

	it('reports ready when the frame has loaded, not when it is mounted', () => {
		const doneLoading = vi.fn()
		// Vue binds methods to the instance; do the same by hand.
		const self = { documentUrl: '/x', frameTitle: 't', theme: 'light', doneLoading }
		for (const [name, method] of Object.entries(component.methods)) {
			self[name] = method.bind(self)
		}
		component.mounted.call(self)
		expect(doneLoading).not.toHaveBeenCalled()
		rendered(self).children[0].data.on.load()
		expect(doneLoading).toHaveBeenCalledTimes(1)
	})

	it('passes an error of the frame on to the Viewer', () => {
		const $emit = vi.fn()
		const event = new Error('boom')
		component.methods.onFrameError.call({ $emit }, event)
		expect($emit).toHaveBeenCalledWith('error', event)
	})

	it('does not wait for a frame that cannot exist', () => {
		const doneLoading = vi.fn()
		component.mounted.call({ documentUrl: null, doneLoading, reportReady: component.methods.reportReady })
		expect(doneLoading).toHaveBeenCalledTimes(1)
	})
})
