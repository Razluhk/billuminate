/*!
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * The table: the server hands it out in parts, the name says what is in it,
 * and the browser downloads it as a CSV.
 */

import { afterEach, describe, expect, it, vi } from 'vitest'
import { fetchTable, MAX_TABLE_IDS, MAX_WAITS, saveTable, tableName, WAIT_MS } from '../../src/table.js'

const answer = (body, ok = true, status = 200) => vi.fn(async () => ({ ok, status, json: async () => body }))

const ids = Array.from({ length: 45 }, (_, i) => String(i + 1))

describe('table', () => {
	afterEach(() => {
		vi.unstubAllGlobals()
		vi.restoreAllMocks()
		vi.useRealTimers()
	})

	it('asks in parts of 20 ids one after the other and joins header and rows', async () => {
		const parts = ['a\r\n', 'b\r\n', 'c\r\n']
		const fetchImpl = vi.fn(async () => ({ ok: true, status: 200, json: async () => ({ header: 'H\r\n', rows: parts.shift() }) }))
		const table = await fetchTable('/t', ids, { fetchImpl, token: 'secret' })
		expect(fetchImpl).toHaveBeenCalledTimes(3)
		expect(fetchImpl.mock.calls.map((call) => call[0])).toEqual([
			`/t?ids=${ids.slice(0, 20).join(',')}`,
			`/t?ids=${ids.slice(20, 40).join(',')}`,
			'/t?ids=41,42,43,44,45',
		])
		expect(fetchImpl.mock.calls[0][1].headers.requesttoken).toBe('secret')
		expect(table).toBe('H\r\na\r\nb\r\nc\r\n')
		expect(MAX_TABLE_IDS).toBe(20)
	})

	it('returns an empty string when every part has no rows', async () => {
		const fetchImpl = answer({ header: 'H\r\n', rows: '' })
		const table = await fetchTable('/t', ['1', '2'], { fetchImpl })
		expect(table).toBe('')
	})

	it('rejects with the status when a part fails, without returning what came before', async () => {
		const many = Array.from({ length: 21 }, (_, i) => String(i + 1))
		const fetchImpl = vi.fn(async (url) => {
			if (url.endsWith('?ids=21')) {
				return { ok: false, status: 500, json: async () => ({ header: 'H\r\n', rows: 'b\r\n' }) }
			}
			return { ok: true, status: 200, json: async () => ({ header: 'H\r\n', rows: 'a\r\n' }) }
		})
		await expect(fetchTable('/t', many, { fetchImpl })).rejects.toThrow(/500/)
	})

	// External review 2026-12-23: 1,201 files are 61 requests, one more than
	// the server takes in a minute, and its 429 threw the whole table away.
	it('waits when the server is asked too often, and keeps what it has', async () => {
		const refused = { ok: false, status: 429 }
		const part = (rows) => ({ ok: true, status: 200, json: async () => ({ header: 'H', rows }) })
		const fetchImpl = vi.fn()
			.mockResolvedValueOnce(part('a')).mockResolvedValueOnce(refused).mockResolvedValueOnce(refused)
			.mockResolvedValueOnce(part('b')).mockResolvedValueOnce(part('c'))
		const wait = vi.fn(async () => {})
		const onPart = vi.fn()
		expect(await fetchTable('/t', ids, { fetchImpl, wait, onPart })).toBe('Habc')
		expect(wait.mock.calls).toEqual([[WAIT_MS], [WAIT_MS]])
		expect(fetchImpl.mock.calls[3][0]).toBe(fetchImpl.mock.calls[1][0])
		expect(onPart.mock.calls.map((call) => call[1])).toEqual([20, 40, 45])
	})

	it('gives up when the server still refuses after more than a minute', async () => {
		const fetchImpl = answer({}, false, 429)
		const wait = vi.fn(async () => {})
		await expect(fetchTable('/t', ['1'], { fetchImpl, wait })).rejects.toThrow(/429/)
		expect(wait).toHaveBeenCalledTimes(MAX_WAITS)
		expect(MAX_WAITS * WAIT_MS).toBeGreaterThan(60000)
	})

	it('rejects when the answer has no rows string', async () => {
		const fetchImpl = answer({})
		await expect(fetchTable('/t', ['1'], { fetchImpl })).rejects.toThrow('table answer has no lines')
	})

	it('names one file after the file itself', () => {
		expect(tableName([{ basename: 'Rechnung.xml' }], 'Rechnungen')).toBe('Rechnung.csv')
		expect(tableName([{ basename: 'A.PDF' }], 'Rechnungen')).toBe('A.csv')
		expect(tableName([{ basename: 'IT01.xml.p7m' }], 'Rechnungen')).toBe('IT01.csv')
		expect(tableName([{ basename: 'x.y.xsig' }], 'Rechnungen')).toBe('x.y.csv')
	})

	it('names several files with the word and the day', () => {
		expect(tableName([{ basename: 'a.xml' }, { basename: 'b.xml' }], 'Rechnungen', new Date(2026, 0, 5))).toBe('Rechnungen 2026-01-05.csv')
	})

	it('hands the table to the browser as a download', () => {
		vi.useFakeTimers()
		const createObjectURL = vi.fn(() => 'blob:x')
		const revokeObjectURL = vi.fn()
		vi.stubGlobal('URL', { createObjectURL, revokeObjectURL })
		const link = { click: vi.fn(), remove: vi.fn() }
		const doc = { createElement: () => link, body: { append: vi.fn() } }
		saveTable('Rechnung.csv', 'a,b\r\n', doc)
		expect(link.href).toBe('blob:x')
		expect(link.download).toBe('Rechnung.csv')
		expect(doc.body.append).toHaveBeenCalledWith(link)
		expect(link.click).toHaveBeenCalledTimes(1)
		expect(link.remove).toHaveBeenCalledTimes(1)
		expect(revokeObjectURL).not.toHaveBeenCalled()
		vi.runAllTimers()
		expect(revokeObjectURL).toHaveBeenCalledWith('blob:x')
	})

	it('gives the blob the CSV type and a byte order mark', async () => {
		let blob
		const createObjectURL = vi.fn((given) => {
			blob = given
			return 'blob:x'
		})
		vi.stubGlobal('URL', { createObjectURL, revokeObjectURL: vi.fn() })
		saveTable('Rechnung.csv', '\uFEFFa,b\r\n', { createElement: () => ({ click: vi.fn(), remove: vi.fn() }), body: { append: vi.fn() } })
		expect(blob.type).toBe('text/csv;charset=utf-8')
		const bytes = new Uint8Array(await blob.arrayBuffer())
		expect([...bytes.slice(0, 3)]).toEqual([0xEF, 0xBB, 0xBF])
	})
})
