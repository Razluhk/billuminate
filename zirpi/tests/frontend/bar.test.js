/*!
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * The bar under the viewer must not run out of it on a narrow screen
 * (second external review 2026-12-18, P2.3: 12 to 106 pixels were cut off at
 * 320 and 390 pixels). Layout needs a browser; this pins the rules that make
 * it wrap, measured in Chromium when they were written.
 */

import { readFileSync } from 'node:fs'
import { describe, expect, it } from 'vitest'

const css = readFileSync(new URL('../../css/main.css', import.meta.url), 'utf8')
function rule(selector) {
	const start = css.indexOf(`${selector} {`)
	return start < 0 ? '' : css.slice(start, css.indexOf('}', start))
}

describe('viewer bar', () => {
	it('wraps its buttons instead of cutting them off', () => {
		expect(rule('.erechnung-viewer__bar')).toMatch(/flex-wrap:\s*wrap/)
	})

	it('gives every button the same look, and the same reaction to mouse and keyboard', () => {
		const buttons = ['compare', 'pdf', 'pay', 'ids', 'copy', 'export', 'print']
		for (const state of ['', ':focus-visible']) {
			for (const button of buttons) {
				expect(css, `${button}${state}`).toMatch(new RegExp(`^\\.erechnung-viewer__${button}${state}(,| \\{)$`, 'm'))
			}
		}
		for (const button of ['copy', 'export', 'print']) {
			expect(css).toMatch(new RegExp(`^\\.erechnung-viewer__${button}:disabled(,| \\{)$`, 'm'))
		}
	})

	it('puts the print notice on a line of its own above the buttons', () => {
		const notice = rule('.erechnung-viewer__bar-notice')
		expect(notice).toMatch(/flex:\s*1 0 100%/)
		expect(notice).toMatch(/order:\s*-1/)
	})
})
