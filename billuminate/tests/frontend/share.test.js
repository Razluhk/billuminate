/*!
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/sharing/public', () => ({ isPublicShare: vi.fn(), getSharingToken: vi.fn() }))

import { getSharingToken, isPublicShare } from '@nextcloud/sharing/public'
import { documentPath } from '../../src/InvoiceViewerComponent.js'
import { endpointBase, publicShareToken, sharedFileProbe } from '../../src/share.js'

describe('share', () => {
	beforeEach(() => {
		vi.clearAllMocks()
	})

	it('publicShareToken() is null when isPublicShare returns false (getSharingToken not called)', () => {
		isPublicShare.mockReturnValue(false)
		expect(publicShareToken()).toBe(null)
		expect(getSharingToken).not.toHaveBeenCalled()
	})

	it("publicShareToken() returns 'abc123' when isPublicShare returns true and getSharingToken returns 'abc123'", () => {
		isPublicShare.mockReturnValue(true)
		getSharingToken.mockReturnValue('abc123')
		expect(publicShareToken()).toBe('abc123')
	})

	it("publicShareToken() is null when isPublicShare returns true and getSharingToken returns '' and also when it returns null", () => {
		isPublicShare.mockReturnValue(true)
		getSharingToken.mockReturnValue('')
		expect(publicShareToken()).toBe(null)

		getSharingToken.mockReturnValue(null)
		expect(publicShareToken()).toBe(null)
	})

	it('publicShareToken() is null when isPublicShare throws an Error', () => {
		isPublicShare.mockImplementation(() => {
			throw new Error('fail')
		})
		expect(publicShareToken()).toBe(null)
	})

	it("endpointBase(null) === '/apps/billuminate' and endpointBase('Ab12') === '/apps/billuminate/s/Ab12'; endpointBase('a/b c') === '/apps/billuminate/s/a%2Fb%20c'", () => {
		expect(endpointBase(null)).toBe('/apps/billuminate')
		expect(endpointBase('Ab12')).toBe('/apps/billuminate/s/Ab12')
		expect(endpointBase('a/b c')).toBe('/apps/billuminate/s/a%2Fb%20c')
	})

	it("documentPath(42, 'dark', false, 'Ab12') === '/apps/billuminate/s/Ab12/document/42?theme=dark' and documentPath(42, 'light-contrast', true, null) === '/apps/billuminate/document/42?theme=light-contrast&fields=1'", () => {
		expect(documentPath(42, 'dark', false, 'Ab12')).toBe('/apps/billuminate/s/Ab12/document/42?theme=dark')
		expect(documentPath(42, 'light-contrast', true, null)).toBe('/apps/billuminate/document/42?theme=light-contrast&fields=1')
	})

	it("documentPath(42, 'dark') without token uses the mocked page state: with isPublicShare true and getSharingToken 'Tok' it returns '/apps/billuminate/s/Tok/document/42?theme=dark'", () => {
		isPublicShare.mockReturnValue(true)
		getSharingToken.mockReturnValue('Tok')
		expect(documentPath(42, 'dark')).toBe('/apps/billuminate/s/Tok/document/42?theme=dark')
	})
})

describe('sharedFileProbe', () => {
	const page = (value) => ({ getElementById: (id) => (id === 'initial-state-billuminate-share-probe' && value !== undefined ? { value } : null) })

	it('reads the probe answer the server put into a share page for one file', () => {
		expect(sharedFileProbe(page(btoa(JSON.stringify({ fileId: '42', format: 'cii' }))))).toEqual({ fileId: '42', format: 'cii' })
	})

	it('is null on any other page and for anything it cannot read', () => {
		expect(sharedFileProbe(page(undefined))).toBeNull()
		expect(sharedFileProbe(page('not base64 json'))).toBeNull()
		expect(sharedFileProbe(page(btoa(JSON.stringify({ fileId: 42 }))))).toBeNull()
		expect(sharedFileProbe(undefined)).toBeNull()
	})
})
