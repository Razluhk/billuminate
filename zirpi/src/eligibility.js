/*!
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Permission } from '@nextcloud/files'
import { sizeIsProbable } from './probe.js'

/**
 * Whether the share (if any) lets the user download the file. Same rule as
 * the Viewer's own canDownload(): "hide download" forbids it, and so does a
 * share attribute permissions/download that is explicitly false. Files gets
 * both from the DAV properties nc:hide-download and nc:share-attributes,
 * which the Files sharing app registers; the server turns the first into
 * "true"/"false" and the DAV parser into a boolean, the second is a JSON
 * string.
 *
 * An attribute that cannot be read is treated as "not allowed": showing the
 * content of a file the owner restricted is the worse mistake.
 *
 * @param {object} node a Files node
 * @return {boolean} false if the share forbids downloading
 */
export function downloadAllowed(node) {
	const attributes = node?.attributes ?? {}

	const hide = attributes['hide-download']
	if (hide === true || hide === 'true' || hide === 1 || hide === '1') {
		return false
	}

	let shareAttributes = attributes['share-attributes']
	if (typeof shareAttributes === 'string') {
		if (shareAttributes === '') {
			return true
		}
		try {
			shareAttributes = JSON.parse(shareAttributes)
		} catch {
			return false
		}
	}
	if (!Array.isArray(shareAttributes)) {
		return true
	}
	const download = shareAttributes.find((attribute) => attribute?.scope === 'permissions' && attribute?.key === 'download')
	// Only an explicit false forbids it, as in the Viewer.
	return download?.value !== false
}

/**
 * Whether the server can look the node up at all: a file among the user's
 * files or in a public share that the user may read.
 *
 * @param {object} node a Files node
 * @return {boolean} whether the server knows the file
 */
export function nodeIsReachable(node) {
	// Not the trash bin or other roots.
	return node?.type === 'file'
		&& Boolean(node.isDavResource && typeof node.root === 'string' && node.root.startsWith('/files'))
		&& Boolean(node.permissions & Permission.READ)
}

/**
 * Everything about a node that can be decided without asking the server,
 * mirroring the guards of the Viewer's own file action (root below /files,
 * read permission, no end-to-end encrypted files) plus what this app adds:
 * no hidden downloads and a size the server will accept.
 *
 * @param {object} node a Files node
 * @return {boolean} whether the node may get the "show e-invoice" action
 */
export function nodeIsEligible(node) {
	if (!nodeIsReachable(node)) {
		return false
	}
	// End-to-end encrypted content cannot be read by the server; the two
	// attributes are those of the files_e2ee app and the Files library.
	if (node.attributes?.['e2ee-is-encrypted'] || node.attributes?.['is-encrypted']) {
		return false
	}
	if (!downloadAllowed(node)) {
		return false
	}
	return sizeIsProbable(node)
}
