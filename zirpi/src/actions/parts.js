/*!
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Small pieces the notices and buttons of the bar share.
 */

/**
 * A line above the buttons, read out when it appears.
 *
 * @param {function(string, object, (string|Array)): object} h the render function
 * @param {string} text what it says
 * @return {object} the line
 */
export function notice(h, text) {
	return h('span', { class: 'erechnung-viewer__bar-notice', attrs: { role: 'status' } }, text)
}

/**
 * The words on a button; a phone has room for the short one only. The button
 * needs an aria-label with the whole name.
 *
 * @param {function(string, object, (string|Array)): object} h the render function
 * @param {string} long the words where there is room
 * @param {string} short the word on a phone
 * @return {Array} both, the stylesheet shows one
 */
export function words(h, long, short) {
	return [
		h('span', { class: 'erechnung-viewer__long' }, long),
		h('span', { class: 'erechnung-viewer__short' }, short),
	]
}
