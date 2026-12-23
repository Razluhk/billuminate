/*!
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Decides from Nextcloud's own theme colours whether the invoice page is drawn
 * light or dark.
 */

export const THEME_LIGHT = 'light'
export const THEME_DARK = 'dark'
export const THEME_LIGHT_CONTRAST = 'light-contrast'
export const THEME_DARK_CONTRAST = 'dark-contrast'

/**
 * Reads a CSS colour and says whether it is a dark surface.
 *
 * Only the notations Nextcloud actually produces for its theme variables are
 * handled: a hex triple or an rgb()/rgba() function.
 *
 * @param {string} color value of a CSS colour property
 * @return {boolean|null} true for dark, false for light, null if unreadable
 */
export function isDarkColor(color) {
	const value = String(color || '').trim().toLowerCase()
	if (value === '') {
		return null
	}

	let rgb = null

	const hex = value.match(/^#([0-9a-f]{3}|[0-9a-f]{6})$/)
	if (hex) {
		const digits = hex[1].length === 3
			? hex[1].split('').map((d) => d + d)
			: [hex[1].slice(0, 2), hex[1].slice(2, 4), hex[1].slice(4, 6)]
		rgb = digits.map((d) => parseInt(d, 16))
	}

	const fn = value.match(/^rgba?\(([^)]+)\)$/)
	if (fn) {
		const parts = fn[1].split(/[\s,/]+/).filter((p) => p !== '').slice(0, 3)
		if (parts.length === 3) {
			const numbers = parts.map((p) => Number.parseFloat(p))
			if (numbers.every((n) => Number.isFinite(n))) {
				rgb = numbers
			}
			// A fully transparent colour (the computed background of an
			// element without one) is rgba(0, 0, 0, 0) and says nothing.
			const alpha = fn[1].split(/[\s,/]+/).filter((p) => p !== '')[3]
			if (alpha !== undefined && Number.parseFloat(alpha) === 0) {
				return null
			}
		}
	}

	if (rgb === null) {
		return null
	}

	// Perceived brightness, the usual weighting; the exact cut only has to
	// separate Nextcloud's light surface from its dark one.
	const brightness = (rgb[0] * 299 + rgb[1] * 587 + rgb[2] * 114) / 1000

	return brightness < 128
}

/**
 * Determines which palette the rendered document should use.
 *
 * The document lives in a sandboxed iframe in an opaque origin and inherits no
 * CSS variables from Nextcloud, so the decision is made out here and travelled
 * to the server as a parameter. Reading Nextcloud's own background is the right
 * source: it already reflects the user's choice, including "follow the system",
 * which a prefers-color-scheme query in the document would get wrong for anyone
 * who picked a fixed theme.
 *
 * @param {Window} [win] window to inspect, injectable for tests
 * @return {string} THEME_LIGHT or THEME_DARK
 */
export function detectTheme(win = typeof window === 'undefined' ? null : window) {
	if (!win?.document?.documentElement || typeof win.getComputedStyle !== 'function') {
		return THEME_LIGHT
	}

	try {
		// Nextcloud sets the theme variables on :root only for the system
		// default (a stylesheet under the prefers-color-scheme media query);
		// a theme the user picked is applied with a [data-theme-*] selector,
		// and those attributes sit on <body>. Reading <html> alone therefore
		// misses an explicitly chosen dark theme on a light system (and the
		// other way round); the computed style of <body> has the right answer
		// in both cases because it inherits :root where nothing else is set.
		const targets = [win.document.body, win.document.documentElement].filter(Boolean)
		for (const property of ['--color-main-background', 'background-color']) {
			for (const target of targets) {
				const dark = isDarkColor(win.getComputedStyle(target).getPropertyValue(property))
				if (dark !== null) {
					if (hasHighContrast(win, targets)) {
						return dark ? THEME_DARK_CONTRAST : THEME_LIGHT_CONTRAST
					}
					return dark ? THEME_DARK : THEME_LIGHT
				}
			}
		}
	} catch {
		// A window we may not read styles from is not worth failing over.
	}

	return THEME_LIGHT
}

/** The media query Nextcloud's "system default" theme follows. */
const SYSTEM_DARK_QUERY = '(prefers-color-scheme: dark)'
const SYSTEM_CONTRAST_QUERY = '(prefers-contrast: more)'

/**
 * Whether a high contrast theme of Nextcloud is active. Both of them (light
 * and dark) give the muted text the full text colour, which no other theme
 * does; that holds for a theme the user picked and for the system default.
 *
 * @param {object} win the window
 * @param {object[]} targets elements to read the variables from
 * @return {boolean} true for a high contrast theme
 */
function hasHighContrast(win, targets) {
	for (const target of targets) {
		const style = win.getComputedStyle(target)
		const text = style.getPropertyValue('--color-main-text').trim().toLowerCase()
		const muted = style.getPropertyValue('--color-text-maxcontrast').trim().toLowerCase()
		if (text !== '' && muted !== '') {
			return text === muted
		}
	}
	return false
}

/**
 * Calls back when the operating system switches between light and dark. A
 * user on the system default theme gets new CSS variables from Nextcloud's
 * media query stylesheet without any change to the DOM, so the attribute
 * observer in the component never sees it.
 *
 * @param {function(): void} callback called after each change
 * @param {Window} [win] window to listen on, injectable for tests
 * @return {function(): void} stops listening
 */
export function watchSystemTheme(callback, win = typeof window === 'undefined' ? null : window) {
	if (typeof win?.matchMedia !== 'function') {
		return () => {}
	}
	// The default theme follows the system both in darkness and in contrast.
	const stops = [SYSTEM_DARK_QUERY, SYSTEM_CONTRAST_QUERY].map((media) => {
		const query = win.matchMedia(media)
		if (typeof query?.addEventListener === 'function') {
			query.addEventListener('change', callback)
			return () => query.removeEventListener('change', callback)
		}
		if (typeof query?.addListener === 'function') {
			// Safari before 14.
			query.addListener(callback)
			return () => query.removeListener(callback)
		}
		return () => {}
	})
	return () => stops.forEach((stop) => stop())
}

/** What Nextcloud changes on its page when another theme is chosen. */
const THEME_ATTRIBUTES = [
	'class',
	'style',
	'data-themes',
	'data-theme-default',
	'data-theme-dark',
	'data-theme-light',
	'data-theme-dark-highcontrast',
	'data-theme-light-highcontrast',
]

/**
 * Calls back whenever the theme may have changed: Nextcloud switches its
 * palette in place, and "follow the system" changes the CSS variables without
 * touching the DOM.
 *
 * @param {function(): void} callback asks detectTheme() for the answer
 * @return {function(): void} stops watching
 */
export function watchTheme(callback) {
	const stopSystem = watchSystemTheme(callback)
	if (typeof MutationObserver !== 'function' || !globalThis.document?.documentElement) {
		return stopSystem
	}
	const observer = new MutationObserver(callback)
	for (const target of [document.documentElement, document.body]) {
		if (target) {
			observer.observe(target, { attributes: true, attributeFilter: THEME_ATTRIBUTES })
		}
	}
	return () => {
		observer.disconnect()
		stopSystem()
	}
}
