/*!
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * The file actions main.js registers: the invoice view is the default click
 * for XML invoices only; on hybrid PDFs it is a second action and the click
 * keeps opening the PDF, which a PDF keeps doing in the PDF viewer.
 */

import { readFileSync } from 'node:fs'
import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'

const registered = []
const mocks = vi.hoisted(() => ({
	emit: vi.fn(),
	user: { uid: 'alice' },
}))

vi.mock('@nextcloud/files', () => ({
	DefaultType: { DEFAULT: 'default', HIDDEN: 'hidden' },
	Permission: { READ: 1 },
	registerFileAction: (action) => registered.push(action),
}))
vi.mock('@nextcloud/l10n', () => ({ t: (app, text) => text }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => path }))
vi.mock('@nextcloud/auth', () => ({ getRequestToken: () => 'token', getCurrentUser: () => mocks.user }))
vi.mock('@nextcloud/event-bus', () => ({ emit: mocks.emit }))

function node(mime, fileid = 1, extra = {}) {
	return {
		type: 'file',
		mime,
		fileid,
		attributes: { etag: 'e' },
		path: '/x',
		root: '/files/alice',
		isDavResource: true,
		permissions: 1,
		...extra,
	}
}

const listeners = new Map()
const handlers = []

describe('file actions', () => {
	beforeAll(async () => {
		globalThis.window = {
			OCA: { Viewer: { openWith: vi.fn(), close: vi.fn(), registerHandler: (handler) => handlers.push(handler) } },
			addEventListener: (type, fn) => listeners.set(type, fn),
			removeEventListener: (type, fn) => {
				if (listeners.get(type) === fn) {
					listeners.delete(type)
				}
			},
		}
		globalThis.document = { addEventListener: () => {} }
		globalThis.fetch = vi.fn(async () => ({ ok: true, json: async () => ({ formats: {} }) }))
		await import('../../src/main.js')
	})

	beforeEach(() => {
		vi.useFakeTimers()
		mocks.user = { uid: 'alice' }
		globalThis.fetch.mockClear()
		mocks.emit.mockClear()
	})

	afterEach(async () => {
		// A probe queued by a test is sent now, not in the middle of the next one.
		await vi.runAllTimersAsync()
		vi.useRealTimers()
	})

	const byId = (id) => registered.find((action) => action.id === id)

	it('both actions carry the drawing of the app icon, in the text colour', () => {
		const drawing = (svg) => svg.match(/fill-rule="evenodd" d="([^"]+)"/)?.[1]
		const app = drawing(readFileSync(new URL('../../img/app.svg', import.meta.url), 'utf8'))
		expect(app).toBeTruthy()
		for (const id of ['waxbill:view', 'waxbill:view-pdf']) {
			expect(drawing(byId(id).iconSvgInline())).toBe(app)
			expect(byId(id).iconSvgInline()).toContain('fill="currentColor"')
		}
	})

	it('registers one action for XML and one for PDF', () => {
		expect(registered.map((action) => action.id).sort()).toEqual(['waxbill:view', 'waxbill:view-pdf'])
	})

	it('makes the invoice view the default click for XML only', () => {
		expect(byId('waxbill:view').default).toBe('default')
		expect(byId('waxbill:view-pdf').default).toBeUndefined()
	})

	it('lets the XML default win against the Viewer action (order 0) and keeps the PDF entry modest', () => {
		expect(byId('waxbill:view').order).toBeLessThan(0)
		expect(byId('waxbill:view-pdf').order).toBeGreaterThan(-50)
		expect(byId('waxbill:view-pdf').order).toBeLessThan(10)
	})

	it('registers the handler with the default theme, like the Text viewer', () => {
		expect(handlers).toHaveLength(1)
		expect(handlers[0].theme).toBe('default')
		expect(handlers[0].group).toBeNull()
	})

	it('leaves each mime type to its own action', () => {
		const xmlAction = byId('waxbill:view')
		const pdfAction = byId('waxbill:view-pdf')
		// A file of the other kind is never even probed by the action.
		expect(xmlAction.enabled({ nodes: [node('application/pdf', 2)] })).toBe(false)
		expect(pdfAction.enabled({ nodes: [node('application/xml', 3)] })).toBe(false)
		expect(globalThis.fetch).not.toHaveBeenCalled()
	})

	it('stays hidden until the probe has answered', () => {
		expect(byId('waxbill:view-pdf').enabled({ nodes: [node('application/pdf', 4)] })).toBe(false)
	})

	describe('what is never probed', () => {
		let nextId = 1000
		const never = async (label, extra, user = { uid: 'alice' }) => {
			mocks.user = user
			expect(byId('waxbill:view').enabled({ nodes: [node('application/xml', nextId++, extra)] }), label).toBe(false)
			await vi.runAllTimersAsync()
			expect(globalThis.fetch, label).not.toHaveBeenCalled()
		}

		it('anything without a logged-in user', () => never('no user', {}, null))
		it('the trash bin', () => never('trash', { root: '/trashbin/alice/trash' }))
		it('anything that is not a DAV resource', () => never('not dav', { isDavResource: false }))
		it('files without read permission', () => never('no read', { permissions: 0 }))
		it('end-to-end encrypted files', () => never('e2ee', { attributes: { etag: 'e', 'e2ee-is-encrypted': true } }))
		it('files whose share hides the download', () => never('hide-download', { attributes: { etag: 'e', 'hide-download': true } }))
		it('files whose share forbids the download', () => never('share attribute', {
			attributes: { etag: 'e', 'share-attributes': '[{"scope":"permissions","key":"download","value":false}]' },
		}))
		it('empty files', () => never('empty', { size: 0 }))
		it('files over the server limit', () => never('too large', { size: 21 * 1024 * 1024 }))
	})

	it('asks once for an eligible file and redraws the row with the answer', async () => {
		globalThis.fetch.mockResolvedValueOnce({ ok: true, json: async () => ({ formats: { 777: 'cii' } }) })
		const action = byId('waxbill:view')
		const file = node('application/xml', 777, { size: 1234 })
		expect(action.enabled({ nodes: [file] })).toBe(false)
		await vi.runAllTimersAsync()
		expect(globalThis.fetch).toHaveBeenCalledTimes(1)
		expect(globalThis.fetch.mock.calls[0][0]).toContain('ids=777')
		expect(mocks.emit).toHaveBeenCalledTimes(1)
		expect(mocks.emit).toHaveBeenCalledWith('files:node:updated', file)
		expect(action.enabled({ nodes: [file] })).toBe(true)
	})

	// The Viewer takes the event for a file that is not in its list as news
	// about the last one that is, and the PDF viewer loses its file
	// (reproduced in Nextcloud 33).
	it('keeps the redraw back while the Viewer is open', async () => {
		globalThis.fetch.mockResolvedValueOnce({ ok: true, json: async () => ({ formats: { 778: 'cii' } }) })
		window.OCA.Viewer.file = '/other.pdf'
		byId('waxbill:view').enabled({ nodes: [node('application/xml', 778, { size: 1234 })] })
		await vi.advanceTimersByTimeAsync(5000)
		expect(globalThis.fetch).toHaveBeenCalledTimes(1)
		expect(mocks.emit).not.toHaveBeenCalled()
		window.OCA.Viewer.file = ''
		await vi.advanceTimersByTimeAsync(1000)
		expect(mocks.emit).toHaveBeenCalledTimes(1)
	})

	// Review 2026-12-21, P2.7: what Files shows of a file changes while the
	// Viewer holds the redraw back. Closing it must not put back a version or
	// an answer that is gone.
	it('does not draw an answer that a later one of the same file replaced', async () => {
		globalThis.fetch.mockResolvedValueOnce({ ok: true, json: async () => ({ formats: { 779: 'cii' } }) })
		window.OCA.Viewer.file = '/other.pdf'
		const action = byId('waxbill:view')
		action.enabled({ nodes: [node('application/xml', 779, { size: 1234, attributes: { etag: 'a' } })] })
		await vi.advanceTimersByTimeAsync(5000)
		globalThis.fetch.mockResolvedValueOnce({ ok: true, json: async () => ({ formats: { 779: 'none' } }) })
		action.enabled({ nodes: [node('application/xml', 779, { size: 1234, attributes: { etag: 'b' } })] })
		await vi.advanceTimersByTimeAsync(5000)
		expect(globalThis.fetch).toHaveBeenCalledTimes(2)
		window.OCA.Viewer.file = ''
		await vi.advanceTimersByTimeAsync(1000)
		expect(mocks.emit).not.toHaveBeenCalled()
	})

	it('does not draw a version that Files replaced before its answer came', async () => {
		globalThis.fetch.mockResolvedValueOnce({ ok: true, json: async () => ({ formats: { 780: 'cii' } }) })
		window.OCA.Viewer.file = '/other.pdf'
		const action = byId('waxbill:view')
		action.enabled({ nodes: [node('application/xml', 780, { size: 1234, attributes: { etag: 'a' } })] })
		await vi.advanceTimersByTimeAsync(5000)
		// Version b is shown, but the server cannot answer for it now.
		globalThis.fetch.mockResolvedValueOnce({ ok: false, status: 503, json: async () => ({}) })
		action.enabled({ nodes: [node('application/xml', 780, { size: 1234, attributes: { etag: 'b' } })] })
		await vi.advanceTimersByTimeAsync(5000)
		window.OCA.Viewer.file = ''
		await vi.advanceTimersByTimeAsync(1000)
		expect(mocks.emit).not.toHaveBeenCalled()
	})

	it('does not take a failed answer for "no invoice"', async () => {
		globalThis.fetch.mockResolvedValueOnce({ ok: false, status: 503, json: async () => ({}) })
		const action = byId('waxbill:view')
		const file = node('application/xml', 888)
		expect(action.enabled({ nodes: [file] })).toBe(false)
		await vi.runAllTimersAsync()
		expect(globalThis.fetch).toHaveBeenCalledTimes(1)
		expect(mocks.emit).not.toHaveBeenCalled()
		// Not asked again right away, but after the pause.
		action.enabled({ nodes: [file] })
		await vi.runAllTimersAsync()
		expect(globalThis.fetch).toHaveBeenCalledTimes(1)
		vi.advanceTimersByTime(61000)
		globalThis.fetch.mockResolvedValueOnce({ ok: true, json: async () => ({ formats: { 888: 'ubl-invoice' } }) })
		action.enabled({ nodes: [file] })
		await vi.runAllTimersAsync()
		expect(globalThis.fetch).toHaveBeenCalledTimes(2)
		expect(action.enabled({ nodes: [file] })).toBe(true)
	})

	it('opens the file with the handler of the app and leaves the back button to the invoice view', async () => {
		const action = byId('waxbill:view')
		await action.exec({ nodes: [node('application/xml', 5)] })
		const call = window.OCA.Viewer.openWith.mock.calls.at(-1)
		expect(call[0]).toBe('waxbill')
		expect(call[1].path).toBe('/x')
		// The view listens itself while it is there (see compare.test.js): a
		// listener added here was lost on the way back from the comparison.
		expect(listeners.has('popstate')).toBe(false)
	})
})
