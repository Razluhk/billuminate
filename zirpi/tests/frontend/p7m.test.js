/*!
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { invoiceMime, MAX_XML_BYTES, P7M_MIME, PROBED_MIMES, sizeIsProbable } from '../../src/probe.js'

describe('P7M_MIME and PROBED_MIMES', () => {
	it('P7M_MIME is application/pkcs7-mime and contained in PROBED_MIMES', () => {
		expect(P7M_MIME).toBe('application/pkcs7-mime')
		expect(PROBED_MIMES).toContain(P7M_MIME)
	})
})

describe('invoiceMime', () => {
	it('detects .p7m with octet-stream by basename (lowercase)', () => {
		const node = { basename: 'IT0123_FPR01.xml.p7m', mime: 'application/octet-stream' }
		expect(invoiceMime(node)).toBe(P7M_MIME)
	})

	it('detects .p7m with octet-stream by basename (uppercase)', () => {
		const node = { basename: 'X.XML.P7M', mime: 'application/octet-stream' }
		expect(invoiceMime(node)).toBe(P7M_MIME)
	})

	it('keeps application/pkcs7-mime when already set', () => {
		const node = { basename: 'x.p7m', mime: 'application/pkcs7-mime' }
		expect(invoiceMime(node)).toBe(P7M_MIME)
	})

	it('returns the node mime for non-p7m files', () => {
		expect(invoiceMime({ basename: 'archive.bin', mime: 'application/octet-stream' })).toBe('application/octet-stream')
		expect(invoiceMime({ basename: 'x.p7m', mime: 'application/pdf' })).toBe('application/pdf')
		expect(invoiceMime({ basename: 'a.xml', mime: 'application/xml' })).toBe('application/xml')
	})

	it('takes a signed Facturae (.xsig) stored as octet-stream for XML', () => {
		expect(invoiceMime({ basename: 'factura.XSIG', mime: 'application/octet-stream' })).toBe('application/xml')
		expect(invoiceMime({ basename: 'factura.xsig', mime: 'application/pdf' })).toBe('application/pdf')
	})

	it('returns undefined for undefined input', () => {
		expect(invoiceMime(undefined)).toBeUndefined()
	})
})

describe('sizeIsProbable', () => {
	it('returns true for small p7m file and false for oversized file', () => {
		const nodeSmall = { basename: 'a.xml.p7m', mime: 'application/octet-stream', size: 1000 }
		expect(sizeIsProbable(nodeSmall)).toBe(true)

		const nodeLarge = { basename: 'a.xml.p7m', mime: 'application/octet-stream', size: MAX_XML_BYTES + 1 }
		expect(sizeIsProbable(nodeLarge)).toBe(false)
	})
})
