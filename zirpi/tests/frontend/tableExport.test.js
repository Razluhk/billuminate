/*!
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * The invoices among the selected files as one table, and what the reader is
 * told about it: how far it is, and what the table holds in the end.
 */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { exportTable, fitsTable, PROGRESS_MS } from '../../src/tableExport.js'

vi.mock('@nextcloud/files', () => ({
	Permission: { READ: 1 },
}))

vi.mock('@nextcloud/l10n', () => ({
	t: (app, text, vars = {}) => text.replace(/\{(\w+)\}/g, (all, key) => vars[key] ?? all),
}))

vi.mock('@nextcloud/router', () => ({
	generateUrl: (path) => path,
}))

vi.mock('../../src/share.js', () => ({
	endpointBase: () => '/apps/zirpi',
}))

function node(fileid, extra = {}) {
	return {
		type: 'file',
		mime: 'application/xml',
		basename: `${fileid}.xml`,
		fileid,
		attributes: {},
		root: '/files/alice',
		isDavResource: true,
		permissions: 1,
		size: 100,
		...extra,
	}
}

const reply = (body) => ({ ok: true, status: 200, json: async () => ({ header: 'H', rows: 'r', ...body }) })

describe('tableExport', () => {
	beforeEach(() => {
		vi.stubGlobal('fetch', vi.fn())
		vi.stubGlobal('URL', { createObjectURL: () => 'blob:x', revokeObjectURL: () => {} })
		const click = vi.fn()
		const remove = vi.fn()
		const append = vi.fn()
		vi.stubGlobal('document', {
			createElement: () => ({ click, remove }),
			body: { append },
		})
		vi.stubGlobal('window', {
			OCP: {
				Toast: { info: vi.fn(), success: vi.fn(), warning: vi.fn() },
			},
		})
	})

	afterEach(() => {
		vi.unstubAllGlobals()
		vi.restoreAllMocks()
	})

	it('fitsTable is true for an empty file, for one of 21 MB and for one with hide-download; false for image/png, folder and trashbin', () => {
		expect(fitsTable(node('1', { size: 0 }))).toBe(true)
		expect(fitsTable(node('2', { size: 21 * 1024 * 1024 }))).toBe(true)
		expect(fitsTable(node('3', { attributes: { 'hide-download': true } }))).toBe(true)
		expect(fitsTable(node('4', { mime: 'image/png' }))).toBe(false)
		expect(fitsTable(node('5', { type: 'folder' }))).toBe(false)
		expect(fitsTable(node('6', { root: '/trashbin/alice' }))).toBe(false)
	})

	it('exports five XML nodes, one fetch, warning with invoices and failures, one table saved', async () => {
		const nodes = [
			node('1'),
			node('2'),
			node('3'),
			node('4', { size: 0 }),
			node('5', { size: 21 * 1024 * 1024 }),
			node('6', { mime: 'image/png' }),
		]
		const fetchMock = globalThis.fetch
		fetchMock.mockResolvedValue(reply({ invoices: 3, failed: 2, skipped: 0 }))
		const result = await exportTable(nodes)
		expect(result).toBe(null)
		expect(fetchMock).toHaveBeenCalledTimes(1)
		expect(fetchMock.mock.calls[0][0]).toMatch(/1,2,3,4,5$/)
		expect(globalThis.window.OCP.Toast.warning).toHaveBeenCalledTimes(1)
		expect(globalThis.window.OCP.Toast.warning.mock.calls[0][0]).toBe('Invoices exported: 3 · Not readable, reason in the table: 2 · Files without an invoice: 1')
		expect(globalThis.window.OCP.Toast.success).not.toHaveBeenCalled()
		expect(globalThis.document.body.append).toHaveBeenCalledTimes(1)
	})

	it('three nodes all invoiced: success called, info not called', async () => {
		const nodes = [node('1'), node('2'), node('3')]
		globalThis.fetch.mockResolvedValue(reply({ invoices: 3, failed: 0, skipped: 0 }))
		const result = await exportTable(nodes)
		expect(globalThis.window.OCP.Toast.success).toHaveBeenCalledWith('Invoices exported: 3', { timeout: 15000 })
		expect(globalThis.window.OCP.Toast.info).not.toHaveBeenCalled()
		expect(result).toBe(null)
	})

	// Nextcloud 35 hands out no element of the notice, only the way to close it.
	it('says how far a long export is, with one notice at a time and not too often', async () => {
		vi.useFakeTimers()
		const open = []
		globalThis.window.OCP.Toast.info.mockImplementation((text) => {
			open.push(text)
			return { hideToast: () => open.splice(open.indexOf(text), 1) }
		})
		const seen = []
		globalThis.fetch.mockImplementation(async () => {
			seen.push([...open])
			vi.advanceTimersByTime(PROGRESS_MS * 0.6)
			return reply({ invoices: 20, failed: 0, skipped: 0 })
		})
		await exportTable(Array.from({ length: 65 }, (_, i) => node(String(i + 1))))
		vi.useRealTimers()
		expect(seen).toEqual([
			['Exporting invoices: 0 of 65 files'],
			['Exporting invoices: 0 of 65 files'],
			['Exporting invoices: 40 of 65 files'],
			['Exporting invoices: 40 of 65 files'],
		])
		expect(open).toEqual([])
	})

	it('window without OCP: result true, one table saved', async () => {
		vi.stubGlobal('window', {})
		const nodes = [node('1'), node('2')]
		globalThis.fetch.mockResolvedValue(reply({ invoices: 2, failed: 0, skipped: 0 }))
		const result = await exportTable(nodes)
		expect(result).toBe(true)
		expect(globalThis.document.body.append).toHaveBeenCalledTimes(1)
	})

	it('fetch answers 500: result false, console.error called once, nothing saved, no success and no warning', async () => {
		const consoleSpy = vi.spyOn(console, 'error').mockImplementation(() => {})
		const nodes = [node('1'), node('2')]
		globalThis.fetch.mockResolvedValue({ ok: false, status: 500, json: async () => ({}) })
		const result = await exportTable(nodes)
		expect(result).toBe(false)
		expect(consoleSpy).toHaveBeenCalledTimes(1)
		expect(globalThis.document.body.append).not.toHaveBeenCalled()
		expect(globalThis.window.OCP.Toast.success).not.toHaveBeenCalled()
		expect(globalThis.window.OCP.Toast.warning).not.toHaveBeenCalled()
	})
})
