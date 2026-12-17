/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { getSharingToken, isPublicShare } from '@nextcloud/sharing/public'

const APP_ID = 'billuminate'

/**
 * The token of the public share link this page shows, or null on any other
 * page (and where the page state cannot be read, as in tests).
 *
 * @return {string|null} the share token
 */
export function publicShareToken() {
	try {
		const token = isPublicShare() ? getSharingToken() : null
		return typeof token === 'string' && token !== '' ? token : null
	} catch (error) {
		return null
	}
}

/**
 * Where the app's endpoints live: per share on a public share page, where
 * the server checks the token, otherwise for the logged-in user.
 *
 * @param {string|null} token the share token, null outside a public share
 * @return {string} path below the Nextcloud root, without a trailing slash
 */
export function endpointBase(token = publicShareToken()) {
	return token === null ? `/apps/${APP_ID}` : `/apps/${APP_ID}/s/${encodeURIComponent(token)}`
}
