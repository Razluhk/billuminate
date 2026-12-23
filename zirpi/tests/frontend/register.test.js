/*!
 * SPDX-FileCopyrightText: 2026 Chris Funk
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
		for (const id of ['zirpi:view', 'zirpi:view-pdf']) {
			expect(drawing(byId(id).iconSvgInline())).toBe(app)
			expect(byId(id).iconSvgInline()).toContain('fill="currentColor"')
		}
	})

	it('registers one action for XML, one for PDF and the export', () => {
		expect(registered.map((action) => action.id).sort()).toEqual(['zirpi:export', 'zirpi:view', 'zirpi:view-pdf'])
	})

	it('makes the invoice view the default click for XML only', () => {
		expect(byId('zirpi:view').default).toBe('default')
		expect(byId('zirpi:view-pdf').default).toBeUndefined()
	})

	it('lets the XML default win against the Viewer action (order 0) and keeps the PDF entry modest', () => {
		expect(byId('zirpi:view').order).toBeLessThan(0)
		expect(byId('zirpi:view-pdf').order).toBeGreaterThan(-50)
		expect(byId('zirpi:view-pdf').order).toBeLessThan(10)
	})

	it('registers the handler with the default theme, like the Text viewer', () => {
		expect(handlers).toHaveLength(1)
		expect(handlers[0].theme).toBe('default')
		expect(handlers[0].group).toBeNull()
	})

	it('leaves each mime type to its own action', () => {
		const xmlAction = byId('zirpi:view')
		const pdfAction = byId('zirpi:view-pdf')
		// A file of the other kind is never even probed by the action.
		expect(xmlAction.enabled({ nodes: [node('application/pdf', 2)] })).toBe(false)
		expect(pdfAction.enabled({ nodes: [node('application/xml', 3)] })).toBe(false)
		expect(globalThis.fetch).not.toHaveBeenCalled()
	})

	it('stays hidden until the probe has answered', () => {
		expect(byId('zirpi:view-pdf').enabled({ nodes: [node('application/pdf', 4)] })).toBe(false)
	})

	describe('what is never probed', () => {
		let nextId = 1000
		const never = async (label, extra, user = { uid: 'alice' }) => {
			mocks.user = user
			expect(byId('zirpi:view').enabled({ nodes: [node('application/xml', nextId++, extra)] }), label).toBe(false)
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
		const action = byId('zirpi:view')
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
		byId('zirpi:view').enabled({ nodes: [node('application/xml', 778, { size: 1234 })] })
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
		const action = byId('zirpi:view')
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
		const action = byId('zirpi:view')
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
		const action = byId('zirpi:view')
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

	describe('the export', () => {
		// The files the server has already answered for.
		const probed = async (formats) => {
			globalThis.fetch.mockResolvedValueOnce({ ok: true, json: async () => ({ formats }) })
			const nodes = Object.keys(formats).map((id) => node('application/xml', Number(id), { basename: `${id}.xml` }))
			nodes.forEach((file) => byId('zirpi:view').enabled({ nodes: [file] }))
			await vi.runAllTimersAsync()
			globalThis.fetch.mockClear()
			return nodes
		}
		const answer = (rows) => globalThis.fetch.mockResolvedValueOnce({ ok: true, status: 200, json: async () => ({ header: 'H', rows }) })
		const links = []

		beforeEach(() => {
			links.length = 0
			vi.stubGlobal('URL', { createObjectURL: () => 'blob:x', revokeObjectURL: () => {} })
			globalThis.document.body = { append: () => {} }
			globalThis.document.createElement = () => {
				const link = { click: () => links.push(link.download), remove: () => {} }
				return link
			}
		})
		afterEach(() => vi.unstubAllGlobals())

		it('is offered from three selected invoices on, and leaves the click alone', async () => {
			const [a, b, c, other] = await probed({ 2001: 'cii', 2002: 'cii', 2003: 'ubl-invoice', 2004: 'none' })
			const action = byId('zirpi:export')
			expect(action.default).toBeUndefined()
			expect(action.enabled({ nodes: [a] })).toBe(false)
			expect(action.enabled({ nodes: [a, b, other, node('image/png', 2005)] })).toBe(false)
			expect(action.enabled({ nodes: [a, b, c] })).toBe(true)
			expect(action.enabled({ nodes: [a, b, c, other] })).toBe(true)
			expect(action.enabled({ nodes: [a, b, other] })).toBe(false)
			expect(action.enabled({ nodes: [] })).toBe(false)
		})

		it('is not offered without a user', async () => {
			const nodes = await probed({ 2011: 'cii', 2012: 'cii', 2013: 'cii' })
			mocks.user = null
			expect(byId('zirpi:export').enabled({ nodes })).toBe(false)
		})

		// Spec change 2026-12-22 (external review, P2): "none" is also the
		// answer for an invoice that cannot be read. The browser left it out
		// without a word; now the server decides and names it with the reason.
		it('leaves it to the server which of the files hold an invoice', async () => {
			const [invoice, other] = await probed({ 2021: 'cii', 2022: 'none' })
			answer('row')
			const nodes = [invoice, other, node('image/png', 2023), node('application/pdf', 2024)]
			expect(await byId('zirpi:export').execBatch({ nodes })).toEqual([true, true, true, true])
			expect(globalThis.fetch).toHaveBeenCalledTimes(1)
			expect(globalThis.fetch.mock.calls[0][0]).toBe('/apps/zirpi/table?ids=2021,2022,2024')
			expect(links).toEqual([expect.stringMatching(/^Invoices \d{4}-\d\d-\d\d\.csv$/)])
		})

		it('says so when there is nothing to save, or the server fails', async () => {
			const nodes = await probed({ 2041: 'cii', 2042: 'cii' })
			answer('')
			expect(await byId('zirpi:export').execBatch({ nodes })).toEqual([false, false])
			const said = vi.spyOn(console, 'error').mockImplementation(() => {})
			globalThis.fetch.mockResolvedValueOnce({ ok: false, status: 503 })
			expect(await byId('zirpi:export').execBatch({ nodes })).toEqual([false, false])
			expect(said).toHaveBeenCalledTimes(1)
			said.mockRestore()
			expect(links).toEqual([])
		})
	})

	it('opens the file with the handler of the app and leaves the back button to the invoice view', async () => {
		const action = byId('zirpi:view')
		await action.exec({ nodes: [node('application/xml', 5)] })
		const call = window.OCA.Viewer.openWith.mock.calls.at(-1)
		expect(call[0]).toBe('zirpi')
		expect(call[1].path).toBe('/x')
		// The view listens itself while it is there (see compare.test.js): a
		// listener added here was lost on the way back from the comparison.
		expect(listeners.has('popstate')).toBe(false)
	})
})
