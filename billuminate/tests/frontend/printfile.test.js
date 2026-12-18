/*!
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Printing and the file shown (second external review 2026-12-18, P3.2): a
 * notice or a late answer of one file does not stay with the next file.
 */

import { describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => path }))
const printInvoice = vi.fn()
vi.mock('../../src/print.js', () => ({ printInvoice: (...args) => printInvoice(...args) }))

import component from '../../src/InvoiceViewerComponent.js'

const self = (extra = {}) => ({ ...component.data(), fileid: 5, ...extra })

describe('print and the file shown', () => {
	it('clears the notice when another file is opened', () => {
		const state = self({ printFailed: true, printRefused: true, printing: true })
		component.watch.fileid.call({ ...state, documentUrl: '/x', reportReady() {} })
		const fresh = { ...state, documentUrl: '/x', reportReady() {} }
		component.watch.fileid.call(fresh)
		expect([fresh.printFailed, fresh.printRefused, fresh.printing]).toEqual([false, false, false])
	})

	it('drops the answer of a print that was asked for the file before', async () => {
		vi.spyOn(console, 'error').mockImplementation(() => {})
		let fail
		printInvoice.mockImplementationOnce(() => new Promise((resolve, reject) => {
			fail = reject
		}))
		const state = { ...self(), documentUrl: '/x', reportReady() {} }
		const running = component.methods.onPrint.call(state)
		component.watch.fileid.call(state)
		fail(new Error('late'))
		await running
		expect(state.printFailed).toBe(false)
		const options = printInvoice.mock.calls.at(-1)[1]
		expect(options.isCurrent()).toBe(false)
	})
})
