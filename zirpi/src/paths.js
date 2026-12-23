/*!
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * The addresses of the server the viewer asks for a file.
 */

import { endpointBase, publicShareToken } from './share.js'

/**
 * @param {number|string} fileId the file to show
 * @param {string} theme light, dark, light-contrast or dark-contrast
 * @param {boolean} [showIds] whether the page shows the ids of the terms (BT-1)
 * @param {string|null} [token] the share token on a public share page
 * @param {string} [version] the etag of the file as it was opened; the server
 *        answers with a notice instead of another version
 * @return {string} path of the invoice page below the Nextcloud root
 */
export function documentPath(fileId, theme, showIds = false, token = publicShareToken(), version = '') {
	const id = String(fileId ?? '')
	if (!/^[1-9][0-9]*$/.test(id)) {
		throw new Error('invalid file id')
	}
	return `${endpointBase(token)}/document/${id}?theme=${encodeURIComponent(theme)}${showIds ? '&fields=1' : ''}${version ? `&version=${encodeURIComponent(version)}` : ''}`
}

/**
 * @param {number|string} fileId the file to sum up
 * @param {string} [version] the etag of the file as it was opened
 * @param {string|null} [token] the share token on a public share page
 * @return {string} path of the plain text summary below the Nextcloud root
 */
export function summaryPath(fileId, version = '', token = publicShareToken()) {
	const id = String(fileId ?? '')
	if (!/^[1-9][0-9]*$/.test(id)) {
		throw new Error('invalid file id')
	}
	return `${endpointBase(token)}/document/${id}/summary${version ? `?version=${encodeURIComponent(version)}` : ''}`
}
