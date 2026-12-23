/*!
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Printing and the file shown (second external review 2026-12-18): print
 * asks for the version that was opened (P2.4), says so when the file has
 * changed since, and a notice or a late answer of one file does not stay
 * with the next file (P3.2).
 */

import { describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => path }))
const printInvoice = vi.fn()
vi.mock('../../src/print.js', () => ({ printInvoice: (...args) => printInvoice(...args) }))

import component from '../../src/InvoiceViewerComponent.js'

const h = (tag, data, children) => ({ tag, data, children })
const self = (extra = {}) => ({ ...component.data(), fileid: 5, etag: '"v1"', ...extra })

describe('print and the file shown', () => {
	it('prints the version that was opened', async () => {
		printInvoice.mockResolvedValueOnce(undefined)
		const state = self()
		await component.methods.onPrint.call(state)
		expect(printInvoice.mock.calls.at(-1)[0]).toBe('/apps/zirpi/document/5?theme=light&version=%22v1%22')
	})

	it('says that the file has changed since it was opened', async () => {
		vi.spyOn(console, 'error').mockImplementation(() => {})
		printInvoice.mockRejectedValueOnce(Object.assign(new Error('refused: changed'), { refusal: 'changed' }))
		const state = self()
		await component.methods.onPrint.call(state)
		expect(state.printFailed).toBe(true)
		expect(state.printChanged).toBe(true)
		const bar = component.render.call({
			...state,
			documentUrl: '/x',
			frameTitle: 't',
			canShowPdf: false,
			onFrameLoad() {},
			onFrameError() {},
			onShowPdf() {},
			onToggleIds() {},
			onPrint() {},
		}, h).children[1].children.filter(Boolean)
		expect(bar[0].children).toBe('The file has changed since it was opened. Open it again to print it.')
	})

	it('clears the notice when another file is opened', () => {
		const state = self({ printFailed: true, printRefused: true, printChanged: true, printing: true })
		component.watch.fileid.call({ ...state, documentUrl: '/x', reportReady() {} })
		const fresh = { ...state, documentUrl: '/x', reportReady() {} }
		component.watch.fileid.call(fresh)
		expect([fresh.printFailed, fresh.printRefused, fresh.printChanged, fresh.printing]).toEqual([false, false, false, false])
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

	// Review 2026-12-21, P2.4: the same file in a new version while its
	// print is still loading: the dialog would show the version before.
	it('drops a print of the version before when the file changes', async () => {
		let done
		printInvoice.mockImplementationOnce(() => new Promise((resolve) => {
			done = resolve
		}))
		const state = { ...self({ printFailed: true }), documentUrl: '/x', reportReady() {} }
		const running = component.methods.onPrint.call(state)
		component.watch.etag.call(state)
		expect(printInvoice.mock.calls.at(-1)[1].isCurrent()).toBe(false)
		expect([state.printing, state.printFailed]).toEqual([false, false])
		done()
		await running
	})

	it('drops a print that is still loading when the viewer is closed (third review 2026-12-18)', async () => {
		let finish
		printInvoice.mockImplementationOnce(() => new Promise((resolve) => {
			finish = resolve
		}))
		const state = { ...self(), documentUrl: '/x', reportReady() {} }
		const running = component.methods.onPrint.call(state)
		const options = printInvoice.mock.calls.at(-1)[1]
		component.beforeDestroy.call(state)
		expect(options.isCurrent()).toBe(false)
		finish()
		await running
	})
})
