/*!
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * The choice "show field numbers" (X-ray), kept in this browser.
 */

const APP_ID = 'zirpi'

/** Where the choice "show field numbers" is kept, in this browser only. */
export const FIELD_IDS_KEY = `${APP_ID}.showFieldIds`

/**
 * The browser's localStorage. Reading the property itself throws a
 * SecurityError when the browser refuses storage, so it is only ever read
 * inside the try of its callers.
 *
 * @param {Storage|undefined} storage the storage a caller passed
 * @return {Storage|undefined} that storage, or localStorage without one
 */
function storageOf(storage) {
	return storage === undefined ? globalThis.localStorage : storage
}

/**
 * @param {Storage|undefined} [storage] where the choice is kept; localStorage without one
 * @return {boolean} the stored choice; false when there is none or no storage
 */
export function readShowIds(storage) {
	try {
		return storageOf(storage)?.getItem(FIELD_IDS_KEY) === '1'
	} catch {
		return false
	}
}

/**
 * @param {boolean} showIds the choice to keep
 * @param {Storage|undefined} [storage] where to keep it; localStorage without one
 */
export function storeShowIds(showIds, storage) {
	try {
		storageOf(storage)?.setItem(FIELD_IDS_KEY, showIds ? '1' : '0')
	} catch {
		// A browser without storage only forgets the choice.
	}
}
