/*!
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * The copy button: the text comes from the server, the clipboard is asked
 * within the click, and every way it can fail is said.
 */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => path }))

import { copyWhenReady, fetchSummary } from '../../src/copy.js'
import component, { summaryPath } from '../../src/InvoiceViewerComponent.js'

const answer = (body, ok = true, status = 200) => vi.fn(async () => ({ ok, status, json: async () => body }))

class Item {
	constructor(data) {
		this.data = data
	}
}

describe('fetchSummary', () => {
	it('asks with the request token and returns the text', async () => {
		const fetchImpl = answer({ text: 'Invoice 1' })
		await expect(fetchSummary('/s', { fetchImpl, token: 'tok' })).resolves.toBe('Invoice 1')
		expect(fetchImpl).toHaveBeenCalledWith('/s', { credentials: 'same-origin', headers: { requesttoken: 'tok', Accept: 'application/json' } })
	})

	it('rejects with the reason of a refusal, and for an answer without a text', async () => {
		await expect(fetchSummary('/s', { fetchImpl: answer({ refusal: 'changed' }) })).rejects.toMatchObject({ refusal: 'changed' })
		await expect(fetchSummary('/s', { fetchImpl: answer([], false, 403) })).rejects.toThrow('403')
		await expect(fetchSummary('/s', { fetchImpl: answer({ text: '' }) })).rejects.toThrow('no text')
		await expect(fetchSummary('/s', { fetchImpl: answer('<html>') })).rejects.toThrow('no text')
	})
})

describe('copyWhenReady', () => {
	it('asks the clipboard before the text has arrived, so the click still counts', async () => {
		let arrive
		const text = new Promise((resolve) => {
			arrive = resolve
		})
		const write = vi.fn(async ([item]) => item.data['text/plain'])
		const done = copyWhenReady(text, { clipboard: { write }, Item })
		expect(write).toHaveBeenCalledTimes(1)
		arrive('Invoice 1')
		await expect(done).resolves.toBe(true)
		const blob = await write.mock.calls[0][0][0].data['text/plain']
		expect(blob.type).toBe('text/plain')
		await expect(blob.text()).resolves.toBe('Invoice 1')
	})

	it('falls back to writeText where the clipboard takes no promise', async () => {
		const writeText = vi.fn(async () => {})
		await expect(copyWhenReady(Promise.resolve('x'), { clipboard: { writeText }, Item: undefined })).resolves.toBe(true)
		const write = vi.fn().mockRejectedValue(new TypeError('no promise'))
		await expect(copyWhenReady(Promise.resolve('x'), { clipboard: { write, writeText }, Item })).resolves.toBe(true)
		expect(writeText).toHaveBeenCalledTimes(2)
	})

	it('says no when the browser refuses or has no clipboard', async () => {
		const refuse = vi.fn().mockRejectedValue(new Error('NotAllowedError'))
		await expect(copyWhenReady(Promise.resolve('x'), { clipboard: { write: refuse, writeText: refuse }, Item })).resolves.toBe(false)
		await expect(copyWhenReady(Promise.resolve('x'), { clipboard: undefined, Item: undefined })).resolves.toBe(false)
	})

	it('passes on that there is no text', async () => {
		const write = vi.fn(async ([item]) => item.data['text/plain'])
		const lost = Promise.reject(Object.assign(new Error('gone'), { refusal: 'changed' }))
		await expect(copyWhenReady(lost, { clipboard: { write }, Item })).rejects.toMatchObject({ refusal: 'changed' })
	})
})

describe('copy button', () => {
	const h = (tag, data, children) => ({ tag, data, children })
	const viewer = (data = {}) => {
		const self = { documentUrl: '/x', frameTitle: 't', fileid: 5, etag: 'e"1', copyState: '', copyText: '', copyRun: 0, printRun: 0, ...data }
		for (const [name, method] of Object.entries(component.methods)) {
			self[name] = method.bind(self)
		}
		return self
	}
	const bar = (self) => component.render.call(self, h).children[1].children.filter(Boolean)

	beforeEach(() => {
		vi.useFakeTimers()
		vi.spyOn(console, 'error').mockImplementation(() => {})
	})
	afterEach(() => {
		vi.useRealTimers()
		vi.unstubAllGlobals()
		vi.restoreAllMocks()
	})

	it('names the file version in its request, and the share on a public page', () => {
		expect(summaryPath(5, 'a b')).toBe('/apps/waxbill/document/5/summary?version=a%20b')
		expect(summaryPath('5', '', 'tok')).toBe('/apps/waxbill/s/tok/document/5/summary')
		expect(() => summaryPath('../5')).toThrow()
	})

	it('has a short word for a phone and its full name for everyone who listens', () => {
		const button = bar(viewer()).find((c) => c.data.class === 'erechnung-viewer__copy')
		expect(button.data.attrs['aria-label']).toBe('Copy summary')
		expect(button.children.map((c) => c.children)).toEqual(['Copy summary', 'Copy'])
	})

	it('says "Copied" for a moment, also to a screen reader', async () => {
		vi.stubGlobal('fetch', answer({ text: 'Invoice 1' }))
		vi.stubGlobal('navigator', { clipboard: { writeText: vi.fn(async () => {}) } })
		const self = viewer()
		const live = () => component.render.call(self, h).children[2]
		expect(live().data.attrs.role).toBe('status')
		expect(live().children).toBe('')
		await self.onCopy()
		expect(self.copyState).toBe('copied')
		expect(bar(self)[0].children).toBe('Copied')
		expect(live().children).toBe('Copied')
		vi.runAllTimers()
		expect(self.copyState).toBe('')
	})

	it('offers the text to select where the browser does not copy', async () => {
		vi.stubGlobal('fetch', answer({ text: 'Invoice 1\nSeller: A' }))
		vi.stubGlobal('navigator', {})
		const self = viewer()
		await self.onCopy()
		expect(self.copyState).toBe('manual')
		const field = bar(self)[0].children[1]
		expect(field.tag).toBe('textarea')
		expect(field.data.domProps.value).toBe('Invoice 1\nSeller: A')
		expect(field.data.attrs.rows).toBe(2)
	})

	it('tells a changed file, a refused one and a failure apart', async () => {
		vi.stubGlobal('navigator', {})
		const said = async (fetchImpl) => {
			vi.stubGlobal('fetch', fetchImpl)
			const self = viewer()
			await self.onCopy()
			return bar(self)[0].children
		}
		expect(await said(answer({ refusal: 'changed' }))).toContain('has changed')
		expect(await said(answer({ refusal: 'too_large' }))).toBe('This file cannot be displayed.')
		expect(await said(answer([], false, 500))).toContain('did not work')
	})

	it('drops an answer for the file before', async () => {
		vi.stubGlobal('fetch', answer({ text: 'Invoice 1' }))
		vi.stubGlobal('navigator', {})
		const self = viewer()
		const running = self.onCopy()
		component.watch.fileid.call(self)
		await running
		expect(self.copyState).toBe('')
		expect(self.copyText).toBe('')
	})
})
