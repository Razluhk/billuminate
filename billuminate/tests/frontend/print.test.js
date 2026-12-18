/*!
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { PRINT_SANDBOX, printInvoice } from '../../src/print.js'

// A stand in for the document: just what printInvoice touches. appendChild
// fires the frame's load event, as a browser does once srcdoc is parsed.

function fakeFetch(ok, status, body) {
	return vi.fn().mockResolvedValue({ ok, status, headers: new Headers(), text: async () => body })
}

function fakeDoc() {
	const frames = []
	const doc = {
		createElement(tag) {
			if (tag !== 'iframe') {
				throw new Error('unexpected tag')
			}
			const frame = {
				attributes: {},
				setAttribute(name, value) {
					this.attributes[name] = value
				},
				getAttribute(name) {
					return this.attributes[name]
				},
				className: '',
				style: { cssText: '' },
				srcdoc: undefined,
				listeners: new Map(),
				addEventListener(type, fn) {
					this.listeners.set(type, fn)
				},
				remove: vi.fn(),
				contentDocument: {
					parts: [{ open: false }, { open: false }],
					querySelectorAll(selector) {
						return selector === 'details' ? this.parts : []
					},
				},
				contentWindow: {
					focus: vi.fn(),
					print: vi.fn(),
					listeners: new Map(),
					addEventListener(type, fn) {
						this.listeners.set(type, fn)
					},
				},
			}
			return frame
		},
		body: {
			appendChild(frame) {
				frames.push(frame)
				const loadFn = frame.listeners.get('load')
				if (loadFn) {
					queueMicrotask(loadFn)
				}
			},
		},
	}
	return { doc, frames }
}

describe('printInvoice', () => {
	beforeEach(() => {
		vi.useFakeTimers()
	})

	afterEach(() => {
		vi.useRealTimers()
	})

	it('PRINT_SANDBOX is exactly allow-modals allow-same-origin and does not contain allow-scripts', () => {
		expect(PRINT_SANDBOX).toBe('allow-modals allow-same-origin')
		expect(PRINT_SANDBOX).not.toContain('allow-scripts')
	})

	it('calls fetchImpl once with the URL and correct options', async () => {
		const url = '/apps/billuminate/document/5?theme=light'
		const fetchImpl = fakeFetch(true, 200, '<!DOCTYPE html><title>x</title>')
		const { doc } = fakeDoc()

		await printInvoice(url, { fetchImpl, doc })

		expect(fetchImpl).toHaveBeenCalledWith(url, {
			credentials: 'same-origin',
			headers: { Accept: 'text/html' },
		})
	})

	it('rejects with an error containing the status on a non-ok response', async () => {
		const fetchImpl = fakeFetch(false, 403, '')
		const { doc, frames } = fakeDoc()

		await expect(printInvoice('/x', { fetchImpl, doc })).rejects.toThrow('403')
		expect(frames).toHaveLength(0)
	})

	it('rejects and prints nothing when the answer came through a redirect (expired session)', async () => {
		const fetchImpl = vi.fn().mockResolvedValue({
			ok: true,
			status: 200,
			redirected: true,
			headers: new Headers(),
			text: async () => '<!DOCTYPE html><title>Login</title>',
		})
		const { doc, frames } = fakeDoc()

		await expect(printInvoice('/x', { fetchImpl, doc })).rejects.toThrow('redirect')
		expect(frames).toHaveLength(0)
	})

	it('rejects and prints nothing when the page is a refusal of the file (external review 2026-12-18, P8)', async () => {
		const fetchImpl = vi.fn().mockResolvedValue({
			ok: true,
			status: 200,
			headers: new Headers({ 'X-ERechnung-Refusal': 'too-large' }),
			text: async () => '<!DOCTYPE html><title>File refused</title>',
		})
		const { doc, frames } = fakeDoc()

		const failure = printInvoice('/x', { fetchImpl, doc })
		await expect(failure).rejects.toThrow('refused')
		await expect(failure).rejects.toMatchObject({ refusal: 'too-large' })
		expect(frames).toHaveLength(0)
	})

	it('opens no dialog when the page answers after another file was opened (second external review 2026-12-18, P3.2)', async () => {
		const fetchImpl = fakeFetch(true, 200, '<!DOCTYPE html><title>x</title>')
		const { doc, frames } = fakeDoc()

		await printInvoice('/x', { fetchImpl, doc, isCurrent: () => false })
		expect(frames).toHaveLength(0)
	})

	it('opens no dialog when another file was opened while the print frame loaded (third review 2026-12-18)', async () => {
		const fetchImpl = fakeFetch(true, 200, '<!DOCTYPE html><title>x</title>')
		const { doc, frames } = fakeDoc()
		let calls = 0
		// Still current when the page has come, no longer once its frame has loaded.
		await printInvoice('/x', { fetchImpl, doc, isCurrent: () => ++calls === 1 })
		expect(frames).toHaveLength(1)
		expect(frames[0].contentWindow.print).not.toHaveBeenCalled()
		expect(frames[0].remove).toHaveBeenCalled()
	})

	it('appends one frame with correct attributes and srcdoc on success', async () => {
		const html = '<!DOCTYPE html><title>x</title>'
		const fetchImpl = fakeFetch(true, 200, html)
		const { doc, frames } = fakeDoc()

		await printInvoice('/x', { fetchImpl, doc })

		expect(frames).toHaveLength(1)
		const frame = frames[0]
		expect(frame.getAttribute('sandbox')).toBe(PRINT_SANDBOX)
		expect(frame.getAttribute('aria-hidden')).toBe('true')
		expect(frame.getAttribute('tabindex')).toBe('-1')
		expect(frame.srcdoc).toBe(html)
	})

	it('opens every folded part of the page before printing', async () => {
		const fetchImpl = fakeFetch(true, 200, '<!DOCTYPE html><title>x</title>')
		const { doc, frames } = fakeDoc()

		await printInvoice('/x', { fetchImpl, doc })

		expect(frames[0].contentDocument.parts.map((part) => part.open)).toEqual([true, true])
		expect(frames[0].contentWindow.print).toHaveBeenCalledTimes(1)
	})

	it('calls contentWindow.focus before print on success', async () => {
		const fetchImpl = fakeFetch(true, 200, '<!DOCTYPE html><title>x</title>')
		const { doc, frames } = fakeDoc()

		await printInvoice('/x', { fetchImpl, doc })

		const view = frames[0].contentWindow
		expect(view.focus).toHaveBeenCalledTimes(1)
		expect(view.print).toHaveBeenCalledTimes(1)
		expect(view.focus.mock.invocationCallOrder[0]).toBeLessThan(
			view.print.mock.invocationCallOrder[0],
		)
	})

	it('removes the frame on afterprint, or after 60 s fallback', async () => {
		const fetchImpl = fakeFetch(true, 200, '<!DOCTYPE html><title>x</title>')
		const { doc, frames } = fakeDoc()

		await printInvoice('/x', { fetchImpl, doc })

		const frame = frames[0]
		const view = frame.contentWindow

		// First run: remove on afterprint
		expect(frame.remove).not.toHaveBeenCalled()
		view.listeners.get('afterprint')()
		expect(frame.remove).toHaveBeenCalledTimes(1)

		// Second run: remove after 60 s without afterprint
		const { doc: doc2, frames: frames2 } = fakeDoc()
		await printInvoice('/x', { fetchImpl, doc: doc2 })
		const frame2 = frames2[0]
		expect(frame2.remove).not.toHaveBeenCalled()
		vi.advanceTimersByTime(60000)
		expect(frame2.remove).toHaveBeenCalledTimes(1)
	})
})
