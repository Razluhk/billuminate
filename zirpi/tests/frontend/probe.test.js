/*!
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createProber, MAX_PDF_BYTES, MAX_PROBE_IDS, MAX_XML_BYTES, PROBE_LATER, PROBE_RETRY_MS, probeKey, sizeIsProbable } from '../../src/probe.js'

const node = (fileid, etag = 'e1') => ({ fileid, attributes: { etag }, mime: 'application/xml', type: 'file' })

describe('probeKey', () => {
	// Spec change 2026-12-18 (fourth review): the key carries the type the file
	// is read as, because a rename can change it while Nextcloud keeps the etag.
	it('combines id, version and the type the file is read as', () => {
		expect(probeKey(node(7, 'abc'))).toBe('7:abc:application/xml')
	})

	it('falls back to the modification time', () => {
		expect(probeKey({ fileid: 7, mtime: new Date(1000) })).toBe('7:1000:')
	})

	it('asks again after a rename that changes the type, with the same etag', () => {
		const signed = { fileid: 7, attributes: { etag: 'abc' }, mime: 'application/octet-stream', basename: 'factura.p7m' }
		const renamed = { ...signed, basename: 'factura.xsig' }
		expect(probeKey(signed)).not.toBe(probeKey(renamed))
	})

	it('has no key without an id', () => {
		expect(probeKey({})).toBe(null)
	})
})

describe('createProber', () => {
	beforeEach(() => vi.useFakeTimers())
	afterEach(() => vi.useRealTimers())

	it('collects requests into one batch and remembers the answers', async () => {
		const fetchFormats = vi.fn(async (ids) => Object.fromEntries(ids.map((id) => [id, id === '1' ? 'cii' : 'none'])))
		const onResult = vi.fn()
		const prober = createProber({ fetchFormats, onResult })

		prober.request(node(1))
		prober.request(node(2))
		prober.request(node(1)) // duplicate while pending
		expect(prober.formatOf(node(1))).toBeUndefined()

		await vi.runAllTimersAsync()

		expect(fetchFormats).toHaveBeenCalledTimes(1)
		expect(fetchFormats).toHaveBeenCalledWith(['1', '2'])
		expect(prober.formatOf(node(1))).toBe('cii')
		expect(prober.formatOf(node(2))).toBe('none')
		expect(onResult).toHaveBeenCalledTimes(2)

		// Known answers are not asked for again.
		prober.request(node(1))
		await vi.runAllTimersAsync()
		expect(fetchFormats).toHaveBeenCalledTimes(1)
	})

	it('knows the answer the server gave with a share page for one file, without asking', async () => {
		const fetchFormats = vi.fn(async () => ({}))
		const prober = createProber({ fetchFormats, onResult: () => {} })

		prober.preset('1', 'cii')
		expect(prober.formatOf(node(1))).toBe('cii')
		expect(prober.formatOf(node(2))).toBeUndefined()
		prober.request(node(1))
		await vi.runAllTimersAsync()
		expect(fetchFormats).not.toHaveBeenCalled()
	})

	it('asks only about the newest type of a file renamed within one batch', async () => {
		const fetchFormats = vi.fn(async (ids) => Object.fromEntries(ids.map((id) => [id, 'p7m'])))
		const prober = createProber({ fetchFormats, onResult: () => {} })
		const asXml = { ...node(7), basename: 'r.xml', mime: 'application/xml' }
		const asP7m = { ...node(7), basename: 'r.xml.p7m', mime: 'application/pkcs7-mime' }
		prober.request(asXml)
		prober.request(asP7m)
		await vi.runAllTimersAsync()
		expect(fetchFormats).toHaveBeenCalledTimes(1)
		expect(fetchFormats).toHaveBeenCalledWith(['7'])
		expect(prober.formatOf(asP7m)).toBe('p7m')
		// The answer about the file as it is now is not stored for its old type.
		expect(prober.formatOf(asXml)).toBeUndefined()
	})

	// One file, read as the type its name gives it; a rename keeps the etag.
	const named = (basename) => ({ fileid: 7, attributes: { etag: 'e' }, mime: 'application/octet-stream', basename })

	it('answers for the first type again when a rename is taken back before the request', async () => {
		const fetchFormats = vi.fn(async () => ({ 7: 'facturae' }))
		const onResult = vi.fn()
		const prober = createProber({ fetchFormats, onResult })
		const back = named('a.xsig')
		prober.request(named('a.xsig'))
		prober.request(named('a.p7m'))
		prober.request(back)
		await vi.runAllTimersAsync()
		expect(fetchFormats.mock.calls).toEqual([[['7']]])
		expect(onResult.mock.calls).toEqual([[back, 'facturae']])
		expect(prober.formatOf(named('a.p7m'))).toBe(undefined)
	})

	it('drops the answer to a file renamed while the request was running and asks for the new type', async () => {
		const answers = []
		const fetchFormats = vi.fn(() => new Promise((resolve) => answers.push(resolve)))
		const onResult = vi.fn()
		const prober = createProber({ fetchFormats, onResult })
		prober.request(named('a.xsig'))
		await vi.runAllTimersAsync()
		const renamed = named('a.p7m')
		prober.request(renamed)
		// The server looked after the rename: "none", but for the new type.
		answers[0]({ 7: 'none' })
		await vi.runAllTimersAsync()
		expect(onResult).not.toHaveBeenCalled()
		answers[1]({ 7: 'fatturapa' })
		await vi.runAllTimersAsync()
		expect(onResult.mock.calls).toEqual([[renamed, 'fatturapa']])
		// Nothing was kept under the old type: it is asked about again.
		expect(prober.formatOf(named('a.xsig'))).toBe(undefined)
		prober.request(named('a.xsig'))
		await vi.runAllTimersAsync()
		expect(fetchFormats).toHaveBeenCalledTimes(3)
	})

	it('asks once more when a rename is taken back while the request was running', async () => {
		const answers = []
		const fetchFormats = vi.fn(() => new Promise((resolve) => answers.push(resolve)))
		const onResult = vi.fn()
		const prober = createProber({ fetchFormats, onResult })
		prober.request(named('a.xsig'))
		await vi.runAllTimersAsync()
		prober.request(named('a.p7m'))
		const back = named('a.xsig')
		prober.request(back)
		// Nobody knows under which name the server looked.
		answers[0]({ 7: 'none' })
		await vi.runAllTimersAsync()
		expect(onResult).not.toHaveBeenCalled()
		answers[1]({ 7: 'facturae' })
		await vi.runAllTimersAsync()
		expect(fetchFormats).toHaveBeenCalledTimes(2)
		expect(onResult.mock.calls).toEqual([[back, 'facturae']])
	})

	it('asks again when the file changed', async () => {
		const fetchFormats = vi.fn(async (ids) => Object.fromEntries(ids.map((id) => [id, 'cii'])))
		const prober = createProber({ fetchFormats, onResult: () => {} })
		prober.request(node(1, 'v1'))
		await vi.runAllTimersAsync()
		expect(prober.formatOf(node(1, 'v2'))).toBeUndefined()
		prober.request(node(1, 'v2'))
		await vi.runAllTimersAsync()
		expect(fetchFormats).toHaveBeenCalledTimes(2)
	})

	it('splits large folders into requests the server accepts', async () => {
		const fetchFormats = vi.fn(async () => ({}))
		const prober = createProber({ fetchFormats, onResult: () => {} })
		for (let i = 1; i <= MAX_PROBE_IDS + 5; i++) {
			prober.request(node(i))
		}
		await vi.runAllTimersAsync()
		expect(fetchFormats).toHaveBeenCalledTimes(2)
		expect(fetchFormats.mock.calls[0][0]).toHaveLength(MAX_PROBE_IDS)
		expect(fetchFormats.mock.calls[1][0]).toHaveLength(5)
	})

	// Changed from "treats a failed request as 'no invoice'": a failed request
	// says nothing about the files and must not be remembered as an answer.
	// The part that stays: a failure does not make the prober loop.
	it('does not take a failed request for "no invoice" and does not loop', async () => {
		const fetchFormats = vi.fn(async () => {
			throw new Error('offline')
		})
		const onResult = vi.fn()
		const prober = createProber({ fetchFormats, onResult })
		prober.request(node(3))
		await vi.runAllTimersAsync()
		expect(prober.formatOf(node(3))).toBeUndefined()
		expect(onResult).not.toHaveBeenCalled()
		prober.request(node(3))
		await vi.runAllTimersAsync()
		expect(fetchFormats).toHaveBeenCalledTimes(1)
	})

	it('takes "later" for one file as no verdict about that file only', async () => {
		// The server could not read file 4 (storage failure); file 5 got a real answer.
		const fetchFormats = vi.fn()
			.mockResolvedValueOnce({ 4: PROBE_LATER, 5: 'cii' })
			.mockImplementation(async (ids) => Object.fromEntries(ids.map((id) => [id, 'ubl-invoice'])))
		const onResult = vi.fn()
		const prober = createProber({ fetchFormats, onResult })
		prober.request(node(4))
		prober.request(node(5))
		await vi.runAllTimersAsync()
		expect(prober.formatOf(node(5))).toBe('cii')
		expect(prober.formatOf(node(4))).toBeUndefined()
		expect(onResult).toHaveBeenCalledTimes(1)
		// Not asked again at once, but after the pause, and then remembered.
		prober.request(node(4))
		await vi.runAllTimersAsync()
		expect(fetchFormats).toHaveBeenCalledTimes(1)
		vi.advanceTimersByTime(PROBE_RETRY_MS + 1000)
		prober.request(node(4))
		await vi.runAllTimersAsync()
		expect(fetchFormats).toHaveBeenCalledTimes(2)
		expect(fetchFormats).toHaveBeenLastCalledWith(['4'])
		expect(prober.formatOf(node(4))).toBe('ubl-invoice')
	})

	it('asks again after the pause and then remembers the real answer', async () => {
		const fetchFormats = vi.fn()
			.mockRejectedValueOnce(new Error('503'))
			.mockImplementation(async (ids) => Object.fromEntries(ids.map((id) => [id, 'cii'])))
		const onResult = vi.fn()
		const prober = createProber({ fetchFormats, onResult })
		prober.request(node(3))
		await vi.runAllTimersAsync()
		vi.advanceTimersByTime(PROBE_RETRY_MS - 1000)
		prober.request(node(3))
		await vi.runAllTimersAsync()
		expect(fetchFormats).toHaveBeenCalledTimes(1)
		vi.advanceTimersByTime(2000)
		prober.request(node(3))
		await vi.runAllTimersAsync()
		expect(fetchFormats).toHaveBeenCalledTimes(2)
		expect(prober.formatOf(node(3))).toBe('cii')
		expect(onResult).toHaveBeenCalledWith(expect.objectContaining({ fileid: 3 }), 'cii')
	})

	it('treats a real answer without the id as "none" for good', async () => {
		const fetchFormats = vi.fn(async () => ({}))
		const prober = createProber({ fetchFormats, onResult: () => {} })
		prober.request(node(9))
		await vi.runAllTimersAsync()
		expect(prober.formatOf(node(9))).toBe('none')
		vi.advanceTimersByTime(PROBE_RETRY_MS * 10)
		prober.request(node(9))
		await vi.runAllTimersAsync()
		expect(fetchFormats).toHaveBeenCalledTimes(1)
	})

	it('rejects an answer that is no object like a failure', async () => {
		const fetchFormats = vi.fn(async () => 'oops')
		const prober = createProber({ fetchFormats, onResult: () => {} })
		prober.request(node(9))
		await vi.runAllTimersAsync()
		expect(prober.formatOf(node(9))).toBeUndefined()
	})

	it('does not send the rest of a batch into a failing server', async () => {
		const fetchFormats = vi.fn(async () => {
			throw new Error('down')
		})
		const prober = createProber({ fetchFormats, onResult: () => {} })
		for (let i = 1; i <= MAX_PROBE_IDS * 2; i++) {
			prober.request(node(i))
		}
		await vi.runAllTimersAsync()
		expect(fetchFormats).toHaveBeenCalledTimes(1)
	})

	it('waits 150 ms or more to collect a batch', async () => {
		const fetchFormats = vi.fn(async () => ({}))
		const prober = createProber({ fetchFormats, onResult: () => {} })
		prober.request(node(1))
		await vi.advanceTimersByTimeAsync(149)
		expect(fetchFormats).not.toHaveBeenCalled()
		await vi.advanceTimersByTimeAsync(151)
		expect(fetchFormats).toHaveBeenCalledTimes(1)
	})

	it('keeps at most one request in flight and chains the next batch', async () => {
		let running = 0
		let peak = 0
		const releases = []
		const fetchFormats = vi.fn((ids) => new Promise((resolve) => {
			running++
			peak = Math.max(peak, running)
			releases.push(() => {
				running--
				resolve(Object.fromEntries(ids.map((id) => [id, 'cii'])))
			})
		}))
		const prober = createProber({ fetchFormats, onResult: () => {} })
		prober.request(node(1))
		await vi.advanceTimersByTimeAsync(300)
		// The first request is still open when Files shows more rows.
		prober.request(node(2))
		await vi.advanceTimersByTimeAsync(300)
		expect(fetchFormats).toHaveBeenCalledTimes(1)
		releases[0]()
		await vi.advanceTimersByTimeAsync(0)
		expect(fetchFormats).toHaveBeenCalledTimes(2)
		releases[1]()
		await vi.runAllTimersAsync()
		expect(peak).toBe(1)
		expect(prober.formatOf(node(2))).toBe('cii')
	})

	it('hands onResult the freshest node Files showed while the request ran', async () => {
		let release
		const fetchFormats = vi.fn(() => new Promise((resolve) => {
			release = () => resolve({ 1: 'cii' })
		}))
		const onResult = vi.fn()
		const prober = createProber({ fetchFormats, onResult })
		const first = { ...node(1), basename: 'old.xml' }
		const renamed = { ...node(1), basename: 'new.xml' }
		prober.request(first)
		await vi.advanceTimersByTimeAsync(300)
		prober.request(renamed)
		release()
		await vi.runAllTimersAsync()
		expect(onResult).toHaveBeenCalledTimes(1)
		expect(onResult.mock.calls[0][0]).toBe(renamed)
	})

	it('does not report an answer for a version that is gone', async () => {
		let release
		const fetchFormats = vi.fn(() => new Promise((resolve) => {
			release = () => resolve({ 1: 'cii' })
		}))
		const onResult = vi.fn()
		const prober = createProber({ fetchFormats, onResult })
		prober.request(node(1, 'v1'))
		await vi.advanceTimersByTimeAsync(300)
		// The file was edited; Files shows the new version before the answer arrives.
		prober.request(node(1, 'v2'))
		release()
		await vi.advanceTimersByTimeAsync(0)
		expect(onResult).not.toHaveBeenCalled()
		expect(prober.formatOf(node(1, 'v2'))).toBeUndefined()
	})
})

describe('sizeIsProbable', () => {
	const sized = (size, mime = 'application/xml') => ({ fileid: 1, size, mime })

	it('skips empty files and files over the server limit', () => {
		expect(sizeIsProbable(sized(0))).toBe(false)
		expect(sizeIsProbable(sized(1))).toBe(true)
		expect(sizeIsProbable(sized(MAX_XML_BYTES))).toBe(true)
		expect(sizeIsProbable(sized(MAX_XML_BYTES + 1))).toBe(false)
		expect(sizeIsProbable(sized(MAX_XML_BYTES + 1, 'text/xml'))).toBe(false)
	})

	it('allows PDFs up to their own, larger limit', () => {
		expect(MAX_PDF_BYTES).toBeGreaterThan(MAX_XML_BYTES)
		expect(sizeIsProbable(sized(MAX_PDF_BYTES, 'application/pdf'))).toBe(true)
		expect(sizeIsProbable(sized(MAX_PDF_BYTES + 1, 'application/pdf'))).toBe(false)
	})

	it('leaves a node of unknown size to the server', () => {
		expect(sizeIsProbable({ fileid: 1, mime: 'application/xml' })).toBe(true)
	})
})
