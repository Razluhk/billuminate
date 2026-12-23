/*!
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * The copy button: the text comes from the server, the clipboard is asked
 * within the click, and every way it can fail is said.
 */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => path }))

import { actionState } from '../../src/actions/state.js'
import { copyWhenReady, fetchSummary } from '../../src/copy.js'
import component from '../../src/InvoiceViewerComponent.js'
import { summaryPath } from '../../src/paths.js'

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

/**
 * Two copies that overlap: the first text arrives last. Whatever way the
 * browser writes, what is in the clipboard at the end belongs to the invoice
 * on the screen.
 */
describe('overlapping copies', () => {
	const viewer = (data) => {
		const self = { documentUrl: '/x', fileid: 5, etag: 'a', copyState: '', copyText: '', copyRun: 0, printRun: 0, ...data }
		for (const [name, method] of Object.entries(component.methods)) {
			self[name] = method.bind(self)
		}
		return self
	}
	const settle = async () => {
		for (let i = 0; i < 20; i++) {
			await Promise.resolve()
		}
	}

	/** A clipboard as browsers have it, with all that was ever put into it. */
	const clipboards = {
		'writeText alone': () => {
			const written = []
			return { written, Item: undefined, clipboard: { writeText: async (text) => void written.push(text) } }
		},
		'ClipboardItem with a promise': () => {
			const written = []
			return {
				written,
				Item,
				clipboard: { write: async ([item]) => void written.push(await (await item.data['text/plain']).text()), writeText: async (text) => void written.push(text) },
			}
		},
		'ClipboardItem refused, then writeText': () => {
			const written = []
			return { written, Item, clipboard: { write: async () => Promise.reject(new Error('NotAllowedError')), writeText: async (text) => void written.push(text) } }
		},
	}

	/** The server: each address answers when the test says so. */
	const server = () => {
		const waiting = new Map()
		vi.stubGlobal('fetch', vi.fn((url) => new Promise((resolve) => {
			waiting.set(url, (text) => resolve({ ok: true, status: 200, json: async () => ({ text }) }))
		})))
		return (part, text) => waiting.get([...waiting.keys()].find((url) => url.includes(part)))(text)
	}

	afterEach(() => {
		vi.unstubAllGlobals()
		vi.restoreAllMocks()
	})

	const changes = {
		'to another file': (self) => {
			self.fileid = 6
			component.watch.fileid.call(self)
		},
		'to another version of the file': (self) => {
			self.etag = 'b'
			component.watch.etag.call(self)
		},
	}
	for (const [how, make] of Object.entries(clipboards)) {
		for (const [where, change] of Object.entries(changes)) {
			it(`${how}: A, then ${where}, then B, and A arrives last`, async () => {
				const { written, Item: ItemClass, clipboard } = make()
				vi.stubGlobal('navigator', { clipboard })
				vi.stubGlobal('ClipboardItem', ItemClass)
				const answerWith = server()
				const self = viewer()
				const first = self.onCopy()
				await settle()
				change(self)
				const second = self.onCopy()
				await settle()
				answerWith(where === 'to another file' ? '/6/' : 'version=b', 'Invoice B')
				await second
				answerWith(where === 'to another file' ? '/5/' : 'version=a', 'Invoice A')
				await first
				expect(written).toEqual(['Invoice B'])
				expect(self.copyState).toBe('copied')
				clearTimeout(self.copyTimer)
			})
		}

		it(`${how}: nothing is written for a viewer that was closed`, async () => {
			const { written, Item: ItemClass, clipboard } = make()
			vi.stubGlobal('navigator', { clipboard })
			vi.stubGlobal('ClipboardItem', ItemClass)
			const answerWith = server()
			const self = viewer()
			const running = self.onCopy()
			await settle()
			component.beforeDestroy.call(self)
			answerWith('/5/', 'Invoice A')
			await running
			expect(written).toEqual([])
			expect(self.copyState).toBe('')
		})
	}

	it('takes away the text to copy by hand when the file has a new version', async () => {
		vi.stubGlobal('navigator', {})
		vi.stubGlobal('fetch', answer({ text: 'Invoice A' }))
		const self = viewer()
		await self.onCopy()
		expect(self.copyText).toBe('Invoice A')
		component.watch.etag.call(self)
		expect(self.copyText).toBe('')
		expect(self.copyState).toBe('')
	})
})

describe('copy button', () => {
	const h = (tag, data, children) => ({ tag, data, children })
	const viewer = (data = {}) => {
		const self = { documentUrl: '/x', frameTitle: 't', fileid: 5, etag: 'e"1', ...actionState(), ...data }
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
		expect(summaryPath(5, 'a b')).toBe('/apps/zirpi/document/5/summary?version=a%20b')
		expect(summaryPath('5', '', 'tok')).toBe('/apps/zirpi/s/tok/document/5/summary')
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

	// Review 2026-12-21, P2.5: with large text the field can fill the viewer;
	// it closes on its own, and the keyboard goes back to the button.
	it('closes the text to copy by hand and puts the focus back on the button', async () => {
		vi.stubGlobal('fetch', answer({ text: 'Invoice 1\nSeller: A' }))
		vi.stubGlobal('navigator', {})
		const button = { focus: vi.fn() }
		const self = viewer()
		self.$el = { querySelector: (selector) => (selector === '.erechnung-viewer__copy' ? button : null) }
		self.$nextTick = (fn) => fn()
		await self.onCopy()
		const close = bar(self)[0].children[2]
		expect(close.tag).toBe('button')
		expect(close.children).toBe('Close')
		close.data.on.click()
		expect(self.copyState).toBe('')
		expect(self.copyText).toBe('')
		expect(button.focus).toHaveBeenCalled()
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

	describe('export button', () => {
		const links = []
		const page = (fetchImpl) => {
			links.length = 0
			vi.stubGlobal('fetch', fetchImpl)
			vi.stubGlobal('URL', { createObjectURL: () => 'blob:x', revokeObjectURL: () => {} })
			vi.stubGlobal('document', { body: { append: () => {} }, createElement: () => {
				const link = { click: () => links.push(link.download), remove: () => {} }
				return link
			} })
			return viewer({ basename: 'Rechnung.pdf', filename: '/a/Rechnung.pdf' })
		}

		it('saves the table of the invoice under the name of its file', async () => {
			const self = page(answer({ text: 'Invoice 1', table: 'H\r\nrow\r\n' }))
			const button = bar(self).find((c) => c.data.class === 'erechnung-viewer__export')
			expect(button.data.attrs['aria-label']).toBe('Export CSV')
			expect(button.children.map((c) => c.children)).toEqual(['Export CSV', 'CSV'])
			await self.onExport()
			expect(links).toEqual(['Rechnung.csv'])
			expect(self.copyState).toBe('')
		})

		it('tells a changed file, a refused one and a failure apart', async () => {
			const said = async (fetchImpl) => {
				const self = page(fetchImpl)
				await self.onExport()
				expect(links).toEqual([])
				return bar(self)[0].children
			}
			expect(await said(answer({ refusal: 'changed' }))).toContain('to export its data')
			expect(await said(answer({ refusal: 'too_large' }))).toBe('This file cannot be displayed.')
			expect(await said(answer([], false, 500))).toContain('export did not work')
			expect(await said(answer({ text: 'Invoice 1' }))).toContain('export did not work')
		})

		// External review 2026-12-22 (P2): any other action dropped a running
		// export, and the reader got neither a file nor a word.
		it('goes on while the reader opens the transfer, copies or prints', async () => {
			for (const action of ['onTransfer', 'onCopy', 'onPrint']) {
				let resolve
				const self = page(vi.fn(() => new Promise((answered) => {
					resolve = answered
				})))
				vi.stubGlobal('navigator', {})
				const running = self.onExport()
				vi.stubGlobal('fetch', answer({ text: 'Invoice 1' }))
				await self[action]()
				expect(bar(self).find((c) => c.data.class === 'erechnung-viewer__export').data.attrs.disabled, action).toBe(true)
				resolve({ ok: true, status: 200, json: async () => ({ text: 'Invoice 1', table: 'H\r\nrow\r\n' }) })
				await running
				expect(links, action).toEqual(['Rechnung.csv'])
				expect(self.exportState).toBe('')
			}
		})

		it('leaves a running copy alone, and clears what another action said', async () => {
			let resolve
			const self = page(vi.fn(() => new Promise((answered) => {
				resolve = answered
			})))
			vi.stubGlobal('navigator', { clipboard: { writeText: vi.fn(async () => {}) } })
			const running = self.onCopy()
			vi.stubGlobal('fetch', answer({ refusal: 'changed' }))
			await self.onExport()
			resolve({ ok: true, status: 200, json: async () => ({ text: 'Invoice 1' }) })
			await running
			expect(self.copyState).toBe('copied')
			expect(self.exportState).toBe('changed')
			await self.onPrint()
			expect([self.copyState, self.exportState]).toEqual(['', ''])
		})

		it('saves nothing for the file before', async () => {
			const self = page(answer({ text: 'Invoice 1', table: 'H' }))
			const running = self.onExport()
			component.watch.fileid.call(self)
			await running
			expect(links).toEqual([])
			expect(self.copyState).toBe('')
		})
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
