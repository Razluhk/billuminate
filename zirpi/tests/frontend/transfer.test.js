/*!
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * The transfer panel: the server decides whether there is a transfer at all,
 * the button opens it, and every row is copied with a click.
 */

import { afterEach, describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => path }))

import { copyRow, transferButton, transferPanel, usableTransfers } from '../../src/actions/transfer.js'
import component from '../../src/InvoiceViewerComponent.js'

const answer = (body, ok = true, status = 200) => vi.fn(async () => ({ ok, status, json: async () => body }))

const h = (tag, data, children) => ({ tag, data, children })

function viewer(data) {
	const self = { ...component.data(), documentUrl: '/x', frameTitle: 't', fileid: 5, etag: 'a', ...data }
	for (const [name, method] of Object.entries(component.methods)) {
		self[name] = method.bind(self)
	}
	return self
}

const form = { title: 'Invoice 1', rows: [{ label: 'IBAN', text: 'DE79 0000', copy: 'DE790000' }, { label: 'Amount', text: '2,792.40 EUR', copy: '2792.40' }] }

describe('transfer panel', () => {
	afterEach(() => {
		vi.unstubAllGlobals()
		vi.restoreAllMocks()
	})

	it('asks once per file and version', async () => {
		const fetchImpl = answer({ text: 'x', transfers: [form] })
		vi.stubGlobal('fetch', fetchImpl)
		const self = viewer()
		await self.loadTransfers()
		await self.loadTransfers()
		expect(fetchImpl).toHaveBeenCalledTimes(1)
		expect(fetchImpl.mock.calls[0][0]).toBe('/apps/zirpi/document/5/summary?version=a')
		expect(self.transfers).toEqual([form])
	})

	// Code review 2026-12-22: one failed request kept the button away until
	// the viewer was closed.
	it('asks again after a request that failed, not after a refusal', async () => {
		vi.spyOn(console, 'error').mockImplementation(() => {})
		vi.stubGlobal('fetch', answer({}, false, 423))
		const self = viewer()
		await self.loadTransfers()
		expect(self.transfers).toEqual([])
		vi.stubGlobal('fetch', answer({ text: 'x', transfers: [form] }))
		await self.loadTransfers()
		expect(self.transfers).toEqual([form])

		const refused = answer({ refusal: 'changed' })
		vi.stubGlobal('fetch', refused)
		const other = viewer()
		await other.loadTransfers()
		await other.loadTransfers()
		expect(refused).toHaveBeenCalledTimes(1)
	})

	it('has no button without a transfer, and no panel before a click', () => {
		expect(transferButton(viewer(), h)).toBeNull()
		const self = viewer({ transfers: [form] })
		const button = transferButton(self, h)
		expect(button.data.attrs['aria-expanded']).toBe('false')
		expect(transferPanel(self, h)).toBeNull()
	})

	it('opens and closes with the button', () => {
		const self = viewer({ transfers: [form] })
		self.onTransfer()
		expect(transferPanel(self, h).tag).toBe('section')
		self.onTransfer()
		expect(transferPanel(self, h)).toBeNull()
	})

	// External review 2026-12-22 (P2): of several invoices in a file only one
	// may ask for a transfer, and it did not say which.
	it('names the invoice when the file holds more than one', () => {
		const titles = (forms) => transferPanel(viewer({ transfers: forms, transferOpen: true }), h)
			.children.slice(1).map((node) => node.children[0]?.children)
		expect(titles([{ ...form, several: true }])).toEqual(['Invoice 1'])
		expect(titles([{ ...form, several: false }])).toEqual([undefined])
	})

	it('copies the value without gaps and keeps the tick', async () => {
		const writeText = vi.fn(async () => {})
		vi.stubGlobal('navigator', { clipboard: { writeText } })
		const self = viewer({ transfers: [form] })
		await copyRow(self, '0-0', form.rows[0])
		expect(writeText).toHaveBeenCalledWith('DE790000')
		expect(self.transferSaid).toBe('IBAN: Copied')
		await copyRow(self, '0-1', form.rows[1])
		expect(self.transferCopied).toEqual(['0-0', '0-1'])
		// The bird that says so on screen is silent to a screen reader.
		expect(self.transferSaid).toBe('Amount: Copied. All copied')
	})

	it('says so once every line of a transfer is copied', () => {
		const last = (transferCopied) => transferPanel(viewer({ transfers: [form, form], transferOpen: true, transferCopied }), h)
			.children.slice(1).map((node) => node.children.at(-1)?.data?.class ?? null)
		expect(last(['0-0'])).toEqual([null, null])
		expect(last(['0-0', '0-1', '1-0'])).toEqual(['erechnung-viewer__done', null])
	})

	it('offers the value to select where the browser does not copy', async () => {
		vi.stubGlobal('navigator', {})
		const self = viewer({ transfers: [form] })
		await copyRow(self, '0-0', form.rows[0])
		expect(self.copyState).toBe('manual')
		expect(self.copyText).toBe('DE790000')
		expect(self.copyLabel).toBe('IBAN')
		expect(self.transferCopied).toEqual([])
	})

	it('drops everything for another file', () => {
		const self = viewer({ transfers: [form], transferOpen: true, transferCopied: ['0-0'] })
		component.watch.fileid.call(self)
		expect(self.transfers).toEqual([])
		expect(self.transferOpen).toBe(false)
		expect(self.transferCopied).toEqual([])
	})

	it('drops an answer for the file before', async () => {
		let resolve
		vi.stubGlobal('fetch', vi.fn(() => new Promise((answered) => {
			resolve = answered
		})))
		const self = viewer()
		const running = self.loadTransfers()
		component.watch.fileid.call(self)
		resolve({ ok: true, status: 200, json: async () => ({ text: 'x', transfers: [form] }) })
		await running
		expect(self.transfers).toEqual([])
	})

	it('leaves out what has nothing to copy', () => {
		expect(usableTransfers(undefined)).toEqual([])
		expect(usableTransfers([{ rows: [] }])).toEqual([])
		expect(usableTransfers([{ rows: [{ copy: '' }] }])).toEqual([])
		expect(usableTransfers([form])).toEqual([form])
	})
})
