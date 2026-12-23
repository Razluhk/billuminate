/*!
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it, vi } from 'vitest'
import { detectTheme, isDarkColor, THEME_DARK, THEME_LIGHT, watchSystemTheme } from '../../src/theme.js'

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

describe('isDarkColor', () => {
	it('reads the hex notation', () => {
		expect(isDarkColor('#ffffff')).toBe(false)
		expect(isDarkColor('#181818')).toBe(true)
		expect(isDarkColor('#FFF')).toBe(false)
		expect(isDarkColor('#000')).toBe(true)
	})

	it('reads the rgb notation', () => {
		expect(isDarkColor('rgb(255, 255, 255)')).toBe(false)
		expect(isDarkColor('rgb(24, 24, 24)')).toBe(true)
		expect(isDarkColor('rgba(24, 24, 24, 0.9)')).toBe(true)
	})

	it('says nothing about what it cannot read', () => {
		for (const value of ['', '   ', 'transparent', 'var(--x)', null, undefined]) {
			expect(isDarkColor(value)).toBeNull()
		}
	})
})

describe('detectTheme', () => {
	it('follows the nextcloud background variable', () => {
		expect(detectTheme(windowWith({ '--color-main-background': '#181818' })))
			.toBe(THEME_DARK)
		expect(detectTheme(windowWith({ '--color-main-background': '#ffffff' })))
			.toBe(THEME_LIGHT)
	})

	it('falls back to the computed background when the variable is empty', () => {
		expect(detectTheme(windowWith({ 'background-color': 'rgb(20, 20, 20)' })))
			.toBe(THEME_DARK)
	})

	it('defaults to light when nothing can be read', () => {
		expect(detectTheme(windowWith({}))).toBe(THEME_LIGHT)
		expect(detectTheme(null)).toBe(THEME_LIGHT)
		expect(detectTheme({})).toBe(THEME_LIGHT)
	})

	it('survives a window that refuses to hand out styles', () => {
		const hostile = {
			document: { documentElement: {} },
			getComputedStyle: () => { throw new Error('denied') },
		}
		expect(detectTheme(hostile)).toBe(THEME_LIGHT)
	})
})

describe('detectTheme on a real Nextcloud page', () => {
	/**
	 * Nextcloud puts the variables of the system default on :root (a
	 * stylesheet under the prefers-color-scheme media query) and those of a
	 * theme the user picked on <body> ([data-theme-dark] and friends), so the
	 * two elements can disagree. See apps/theming ThemeInjectionService and
	 * ThemingController::getThemeStylesheet.
	 *
	 * @param {string} html value of --color-main-background on <html>
	 * @param {string} body value on <body>
	 * @return {object} a window stand in
	 */
	function pageWith(html, body) {
		const documentElement = { name: 'html' }
		const bodyElement = { name: 'body' }
		return {
			document: { documentElement, body: bodyElement },
			getComputedStyle: (element) => ({
				getPropertyValue: (name) => (name === '--color-main-background' ? (element === bodyElement ? body : html) : ''),
			}),
		}
	}

	it('sees an explicitly chosen dark theme on a light system', () => {
		expect(detectTheme(pageWith('#ffffff', '#171717'))).toBe(THEME_DARK)
	})

	it('sees an explicitly chosen light theme on a dark system', () => {
		expect(detectTheme(pageWith('#171717', '#ffffff'))).toBe(THEME_LIGHT)
	})

	it('follows :root when nothing is set on the body', () => {
		expect(detectTheme(pageWith('#171717', ''))).toBe(THEME_DARK)
		expect(detectTheme(pageWith('#ffffff', ''))).toBe(THEME_LIGHT)
	})

	it('does not take a transparent background for black', () => {
		expect(isDarkColor('rgba(0, 0, 0, 0)')).toBeNull()
		expect(isDarkColor('rgb(0 0 0 / 0)')).toBeNull()
		expect(isDarkColor('rgba(0, 0, 0, 0.5)')).toBe(true)
	})
})

describe('watchSystemTheme', () => {
	it('calls back on a change of prefers-color-scheme and stops when told to', () => {
		const query = { addEventListener: vi.fn(), removeEventListener: vi.fn() }
		const win = { matchMedia: vi.fn(() => query) }
		const callback = vi.fn()
		const stop = watchSystemTheme(callback, win)
		expect(win.matchMedia).toHaveBeenCalledWith('(prefers-color-scheme: dark)')
		expect(query.addEventListener).toHaveBeenCalledWith('change', callback)
		stop()
		expect(query.removeEventListener).toHaveBeenCalledWith('change', callback)
	})

	it('copes with the old listener API and with no matchMedia', () => {
		const query = { addListener: vi.fn(), removeListener: vi.fn() }
		const callback = vi.fn()
		watchSystemTheme(callback, { matchMedia: () => query })()
		expect(query.addListener).toHaveBeenCalledWith(callback)
		expect(query.removeListener).toHaveBeenCalledWith(callback)
		expect(() => watchSystemTheme(callback, {})()).not.toThrow()
		expect(() => watchSystemTheme(callback, null)()).not.toThrow()
	})
})
