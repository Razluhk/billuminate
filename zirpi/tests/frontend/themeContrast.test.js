/*!
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it, vi } from 'vitest'
import { detectTheme, THEME_DARK, THEME_DARK_CONTRAST, THEME_LIGHT, THEME_LIGHT_CONTRAST, watchSystemTheme } from '../../src/theme.js'

/**
 * @param {object} properties the CSS properties the fake window reports
 * @return {object} a window stand in
 */
function windowWith(properties) {
	return {
		document: { documentElement: {} },
		getComputedStyle: () => ({
			getPropertyValue: (name) => properties[name] ?? '',
		}),
	}
}

describe('detectTheme contrast', () => {
	it('returns THEME_LIGHT for light background with distinct text colours', () => {
		expect(detectTheme(windowWith({
			'--color-main-background': '#ffffff',
			'--color-main-text': '#222222',
			'--color-text-maxcontrast': '#6b6b6b',
		}))).toBe(THEME_LIGHT)
	})

	it('returns THEME_LIGHT_CONTRAST for light background with identical text colours', () => {
		expect(detectTheme(windowWith({
			'--color-main-background': '#ffffff',
			'--color-main-text': '#000000',
			'--color-text-maxcontrast': '#000000',
		}))).toBe(THEME_LIGHT_CONTRAST)
	})

	it('returns THEME_DARK_CONTRAST for dark background with identical text colours', () => {
		expect(detectTheme(windowWith({
			'--color-main-background': '#000000',
			'--color-main-text': '#ffffff',
			'--color-text-maxcontrast': '#ffffff',
		}))).toBe(THEME_DARK_CONTRAST)
	})

	it('returns THEME_DARK for dark background with distinct text colours', () => {
		expect(detectTheme(windowWith({
			'--color-main-background': '#181818',
			'--color-main-text': '#ebebeb',
			'--color-text-maxcontrast': '#a5a5a5',
		}))).toBe(THEME_DARK)
	})

	it('ignores case and spaces in text colours', () => {
		expect(detectTheme(windowWith({
			'--color-main-background': '#000',
			'--color-main-text': ' #FFFFFF ',
			'--color-text-maxcontrast': '#ffffff',
		}))).toBe(THEME_DARK_CONTRAST)
	})
})

describe('watchSystemTheme contrast query', () => {
	it('registers on both prefers-color-scheme and prefers-contrast media queries', () => {
		const recorded = []
		const query0 = { addEventListener: vi.fn(), removeEventListener: vi.fn() }
		const query1 = { addEventListener: vi.fn(), removeEventListener: vi.fn() }
		const win = {
			matchMedia: (media) => {
				recorded.push(media)
				return media === '(prefers-color-scheme: dark)' ? query0 : query1
			},
		}
		const callback = () => {}
		const stop = watchSystemTheme(callback, win)

		expect(recorded).toContain('(prefers-color-scheme: dark)')
		expect(recorded).toContain('(prefers-contrast: more)')

		stop()

		expect(query0.removeEventListener).toHaveBeenCalledTimes(1)
		expect(query1.removeEventListener).toHaveBeenCalledTimes(1)
	})
})
