/*!
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Constants that exist on both sides of the language boundary are written
 * down twice; these checks turn a forgotten second edit into a red test. The
 * PHP side is read as text on purpose: the point is to compare the sources.
 */

import { readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { describe, expect, it } from 'vitest'
import { IFRAME_SANDBOX } from '../../src/InvoiceViewerComponent.js'
import { documentPath } from '../../src/paths.js'
import { MAX_PDF_BYTES, MAX_PROBE_IDS, MAX_XML_BYTES, PROBE_LATER, PROBED_MIMES, SHOWN_FORMATS } from '../../src/probe.js'
import { MAX_TABLE_IDS } from '../../src/table.js'

const appRoot = join(dirname(fileURLToPath(import.meta.url)), '..', '..')
const read = (path) => readFileSync(join(appRoot, path), 'utf8')

const stringIn = (source, name) => source.match(new RegExp(`${name}\\s*=\\s*'([^']*)'`))?.[1] ?? null
function listIn(source, name) {
	const match = source.match(new RegExp(`${name}\\s*=\\s*\\[([^\\]]*)\\]`, 's'))
	return match ? [...match[1].matchAll(/'([^']+)'/g)].map((m) => m[1]) : null
}

describe('constants shared between PHP and JS', () => {
	it('iframe sandbox matches SandboxPolicy::SANDBOX_TOKENS', () => {
		expect(stringIn(read('lib/Http/SandboxPolicy.php'), 'SANDBOX_TOKENS')).toBe(IFRAME_SANDBOX)
	})

	it('never allows scripts or same-origin in the frame', () => {
		expect(IFRAME_SANDBOX).not.toContain('allow-scripts')
		expect(IFRAME_SANDBOX).not.toContain('allow-same-origin')
	})

	it('files per request match the limits of DocumentController', () => {
		const php = read('lib/Controller/DocumentController.php')
		expect(Number(php.match(/MAX_PROBE_IDS\s*=\s*(\d+)/)?.[1])).toBe(MAX_PROBE_IDS)
		expect(Number(php.match(/MAX_TABLE_IDS\s*=\s*(\d+)/)?.[1])).toBe(MAX_TABLE_IDS)
	})

	it('the "ask again later" answer matches DocumentPages::PROBE_LATER and is no format', () => {
		expect(stringIn(read('lib/Service/DocumentPages.php'), 'PROBE_LATER')).toBe(PROBE_LATER)
		expect(SHOWN_FORMATS).not.toContain(PROBE_LATER)
	})

	it('size limits match XmlLoader::MAX_XML_BYTES and PdfExtractor::MAX_PDF_BYTES', () => {
		// The PHP side writes them as "20 * 1024 * 1024".
		const bytes = (source, name) => {
			const match = source.match(new RegExp(`${name}\\s*=\\s*(\\d+(?:\\s*\\*\\s*\\d+)*)\\s*;`))
			return match ? match[1].split('*').reduce((product, factor) => product * Number(factor.trim()), 1) : null
		}
		expect(bytes(read('lib/Service/XmlLoader.php'), 'MAX_XML_BYTES')).toBe(MAX_XML_BYTES)
		expect(bytes(read('lib/Service/PdfExtractor.php'), 'MAX_PDF_BYTES')).toBe(MAX_PDF_BYTES)
	})

	it('probed mimes match InvoiceSource', () => {
		const php = read('lib/Service/InvoiceSource.php')
		const phpMimes = [...listIn(php, 'XML_MIMES'), stringIn(php, 'PDF_MIME'), stringIn(php, 'P7M_MIME')]
		expect([...PROBED_MIMES].sort()).toEqual(phpMimes.sort())
	})

	it('shown formats are Detector formats other than none', () => {
		const php = read('lib/Service/Detector.php')
		const formats = ['UBL_INVOICE', 'UBL_CREDITNOTE', 'CII', 'ZUGFERD1', 'FATTURAPA', 'KSEF', 'EBINTERFACE', 'FACTURAE'].map((name) => stringIn(php, `const ${name}`))
		expect([...SHOWN_FORMATS].sort()).toEqual(formats.sort())
	})
})

describe('documentPath', () => {
	it('builds the document route with the theme', () => {
		expect(documentPath(42, 'dark')).toBe('/apps/zirpi/document/42?theme=dark')
	})

	it('refuses anything but a positive integer id', () => {
		for (const bad of [null, '', '0', '01', '1/../2', 'abc', -1]) {
			expect(() => documentPath(bad, 'light')).toThrow()
		}
	})
})
