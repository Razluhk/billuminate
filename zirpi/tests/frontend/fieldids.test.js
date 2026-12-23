/*!
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => path }))

import { FIELD_IDS_KEY, readShowIds, storeShowIds } from '../../src/fieldIds.js'
import component from '../../src/InvoiceViewerComponent.js'
import { documentPath } from '../../src/paths.js'

const h = (tag, data, children) => ({ tag, data, children })

function fakeStorage(initial = {}) {
	const data = { ...initial }
	return {
		data,
		getItem: (k) => (k in data ? data[k] : null),
		setItem: (k, v) => { data[k] = String(v) },
	}
}

describe('field ids', () => {
	it('documentPath builds the correct URL with and without showIds', () => {
		expect(documentPath(42, 'dark', true)).toBe('/apps/zirpi/document/42?theme=dark&fields=1')
		expect(documentPath(42, 'dark', false)).toBe('/apps/zirpi/document/42?theme=dark')
		expect(documentPath(42, 'dark')).toBe('/apps/zirpi/document/42?theme=dark')
		// Second external review 2026-12-18 (P2.4): the page is pinned to the opened version.
		expect(documentPath(42, 'light', false, undefined, '"6584f1a2"')).toBe('/apps/zirpi/document/42?theme=light&version=%226584f1a2%22')
	})

	it('FIELD_IDS_KEY has the expected value', () => {
		expect(FIELD_IDS_KEY).toBe('zirpi.showFieldIds')
	})

	it('readShowIds returns true only when the key is "1"', () => {
		const s1 = fakeStorage({ [FIELD_IDS_KEY]: '1' })
		expect(readShowIds(s1)).toBe(true)

		const s0 = fakeStorage({ [FIELD_IDS_KEY]: '0' })
		expect(readShowIds(s0)).toBe(false)

		const sEmpty = fakeStorage()
		expect(readShowIds(sEmpty)).toBe(false)

		expect(readShowIds(undefined)).toBe(false)
	})

	it('readShowIds returns false when getItem throws', () => {
		const badStorage = {
			getItem: () => { throw new Error('denied') },
		}
		expect(readShowIds(badStorage)).toBe(false)
	})

	it('storeShowIds writes the correct value and tolerates setItem errors', () => {
		const s1 = fakeStorage()
		storeShowIds(true, s1)
		expect(s1.data[FIELD_IDS_KEY]).toBe('1')

		const s0 = fakeStorage()
		storeShowIds(false, s0)
		expect(s0.data[FIELD_IDS_KEY]).toBe('0')

		const badStorage = {
			setItem: () => { throw new Error('denied') },
		}
		expect(() => storeShowIds(true, badStorage)).not.toThrow()
	})

	it('onToggleIds flips showIds and calls storeShowIds', () => {
		const self = { showIds: false }
		component.methods.onToggleIds.call(self)
		expect(self.showIds).toBe(true)

		component.methods.onToggleIds.call(self)
		expect(self.showIds).toBe(false)
	})

	it('renders the bar with the ids button before the print button', () => {
		const self = {
			documentUrl: '/x',
			frameTitle: 't',
			showIds: true,
			printing: false,
			printFailed: false,
			onFrameLoad() {},
			onFrameError() {},
			onToggleIds() {},
			onPrint() {},
		}
		const tree = component.render.call(self, h)
		const bar = tree.children[1]
		const buttons = bar.children.filter((c) => c !== null).filter((c) => c.tag === 'button')
		const idsButton = buttons.find((b) => b.data.class === 'erechnung-viewer__ids')
		expect(idsButton.data.attrs['aria-pressed']).toBe('true')
		const printButton = buttons.find((b) => b.data.class === 'erechnung-viewer__print')
		expect(buttons.indexOf(idsButton)).toBeLessThan(buttons.indexOf(printButton))
	})
})

describe('field ids with a refused storage (external review 2026-12-18, P7)', () => {
	it('reads, stores and builds the component data when the browser refuses localStorage', () => {
		const original = Object.getOwnPropertyDescriptor(globalThis, 'localStorage')
		Object.defineProperty(globalThis, 'localStorage', {
			configurable: true,
			get() {
				throw new DOMException('The operation is insecure.', 'SecurityError')
			},
		})
		try {
			expect(readShowIds()).toBe(false)
			expect(() => storeShowIds(true)).not.toThrow()
			expect(component.data().showIds).toBe(false)
		} finally {
			if (original) {
				Object.defineProperty(globalThis, 'localStorage', original)
			} else {
				delete globalThis.localStorage
			}
		}
	})
})
