/*!
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/files', () => ({ Permission: { READ: 1 } }))

import { downloadAllowed, nodeIsEligible } from '../../src/eligibility.js'

function file(extra = {}) {
	return {
		type: 'file',
		mime: 'application/xml',
		fileid: 1,
		root: '/files/alice',
		isDavResource: true,
		permissions: 1,
		attributes: {},
		...extra,
	}
}

describe('downloadAllowed (the Viewer canDownload rule)', () => {
	it('allows nodes without share information', () => {
		expect(downloadAllowed(file())).toBe(true)
		expect(downloadAllowed(file({ attributes: { 'share-attributes': '[]' } }))).toBe(true)
		expect(downloadAllowed(file({ attributes: { 'share-attributes': '' } }))).toBe(true)
	})

	it('refuses a share with hidden download, as boolean or as text', () => {
		expect(downloadAllowed(file({ attributes: { 'hide-download': true } }))).toBe(false)
		expect(downloadAllowed(file({ attributes: { 'hide-download': 'true' } }))).toBe(false)
		expect(downloadAllowed(file({ attributes: { 'hide-download': false } }))).toBe(true)
	})

	it('refuses an explicit permissions/download = false, as JSON text or as array', () => {
		const forbid = [{ scope: 'permissions', key: 'download', value: false }]
		expect(downloadAllowed(file({ attributes: { 'share-attributes': JSON.stringify(forbid) } }))).toBe(false)
		expect(downloadAllowed(file({ attributes: { 'share-attributes': forbid } }))).toBe(false)
	})

	it('allows an attribute set to true and attributes of other scopes or keys', () => {
		const allow = [{ scope: 'permissions', key: 'download', value: true }]
		const other = [{ scope: 'other', key: 'download', value: false }, { scope: 'permissions', key: 'x', value: false }]
		expect(downloadAllowed(file({ attributes: { 'share-attributes': JSON.stringify(allow) } }))).toBe(true)
		expect(downloadAllowed(file({ attributes: { 'share-attributes': JSON.stringify(other) } }))).toBe(true)
	})

	it('treats share attributes it cannot read as "not allowed"', () => {
		expect(downloadAllowed(file({ attributes: { 'share-attributes': '{not json' } }))).toBe(false)
	})
})

describe('nodeIsEligible', () => {
	it('accepts a plain file in the user files', () => {
		expect(nodeIsEligible(file())).toBe(true)
		expect(nodeIsEligible(file({ size: 100 }))).toBe(true)
	})

	it('refuses what the Viewer action refuses', () => {
		expect(nodeIsEligible(file({ type: 'folder' }))).toBe(false)
		expect(nodeIsEligible(file({ root: '/trashbin/alice/trash' }))).toBe(false)
		expect(nodeIsEligible(file({ root: undefined }))).toBe(false)
		expect(nodeIsEligible(file({ isDavResource: false }))).toBe(false)
		expect(nodeIsEligible(file({ permissions: 0 }))).toBe(false)
		expect(nodeIsEligible(file({ permissions: 2 }))).toBe(false)
		expect(nodeIsEligible(file({ attributes: { 'e2ee-is-encrypted': 1 } }))).toBe(false)
		expect(nodeIsEligible(file({ attributes: { 'is-encrypted': 1 } }))).toBe(false)
	})

	it('refuses what this app adds: forbidden download and sizes the server refuses', () => {
		expect(nodeIsEligible(file({ attributes: { 'hide-download': true } }))).toBe(false)
		expect(nodeIsEligible(file({ size: 0 }))).toBe(false)
		expect(nodeIsEligible(file({ size: 21 * 1024 * 1024 }))).toBe(false)
	})
})
