/*!
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { readdirSync, readFileSync } from 'node:fs'
import { join } from 'node:path'
import { defineConfig } from 'vite'

/** Written at the top of js/main.js; the minifier would drop a plain banner. */
const BANNER = '/*! SPDX-FileCopyrightText: 2026 Chris Funk\n * SPDX-License-Identifier: AGPL-3.0-or-later\n * Third-party licences: main.js.license */'

/**
 * @param {string} moduleId absolute path of a bundled module
 * @return {string|null} the package directory below node_modules, or null for own code
 */
function packageDirOf(moduleId) {
	const normalised = moduleId.replace(/\\/g, '/').split('?')[0]
	const marker = '/node_modules/'
	const at = normalised.lastIndexOf(marker)
	if (at === -1) {
		return null
	}
	const rest = normalised.slice(at + marker.length).split('/')
	const name = rest[0].startsWith('@') ? `${rest[0]}/${rest[1]}` : rest[0]
	return normalised.slice(0, at + marker.length) + name
}

/**
 * Writes js/main.js.license (the Nextcloud convention for a bundle) from the
 * modules that really ended up in the bundle: each package with its version,
 * its licence identifier and the licence file the package ships, which holds
 * the copyright and permission notice MIT, ISC and similar licences require.
 * Generated from the build so that it cannot drift from the bundle. A package
 * that ships no licence file fails the build instead of being left out.
 *
 * @return {import('vite').Plugin}
 */
function licenseFile() {
	return {
		name: 'erechnung-license-file',
		generateBundle(options, bundle) {
			const packages = new Set()
			for (const chunk of Object.values(bundle)) {
				if (chunk.type !== 'chunk') {
					continue
				}
				for (const [id, info] of Object.entries(chunk.modules ?? {})) {
					const dir = packageDirOf(id)
					// A module that was shaken out entirely renders to nothing.
					if (dir === null || info.renderedLength === 0) {
						continue
					}
					packages.add(dir)
				}
			}

			const entries = [...packages].map((dir) => {
				const manifest = JSON.parse(readFileSync(join(dir, 'package.json'), 'utf8'))
				const licenseName = readdirSync(dir).find((name) => /^(licen[cs]e|copying)(\.|$)/i.test(name))
				const spdx = typeof manifest.license === 'string' ? manifest.license : manifest.license?.type
				if (!spdx) {
					throw new Error(`${manifest.name}@${manifest.version} declares no licence`)
				}
				let text
				if (licenseName) {
					text = readFileSync(join(dir, licenseName), 'utf8').replace(/\r\n/g, '\n').trim()
				} else if (/^(A|L)?GPL-/.test(spdx)) {
					// Copyleft code needs no notice text to be carried along
					// (the app is AGPL itself); the declaration is recorded.
					const author = typeof manifest.author === 'string' ? manifest.author : manifest.author?.name
					const repository = typeof manifest.repository === 'string' ? manifest.repository : manifest.repository?.url
					text = [
						'This package ships no licence file. Licence as declared in its package.json.',
						author ? `Author: ${author}` : null,
						repository ? `Source: ${repository}` : null,
					].filter(Boolean).join('\n')
				} else {
					// MIT, ISC, BSD and the like require the notice to travel with the code.
					throw new Error(`${manifest.name}@${manifest.version} (${spdx}) is in the bundle but ships no licence file`)
				}
				return { name: manifest.name, version: manifest.version, spdx, text }
			}).sort((a, b) => a.name.localeCompare(b.name))

			// The header of the generated file, not of this one.
			// REUSE-IgnoreStart
			const parts = [
				'SPDX-FileCopyrightText: 2026 Chris Funk',
				'SPDX-License-Identifier: AGPL-3.0-or-later',
				'',
				'js/main.js is built from the sources in src/ and bundles the third-party',
				'packages below. Each is listed with its version and its licence identifier,',
				'followed by the licence text the package ships.',
				'',
			]
			// REUSE-IgnoreEnd
			// Packages that ship the same text (the Nextcloud libraries all carry
			// the GPL) share one copy of it.
			const groups = new Map()
			for (const entry of entries) {
				groups.set(entry.text, [...(groups.get(entry.text) ?? []), entry])
			}
			for (const [text, members] of groups) {
				parts.push('='.repeat(72))
				for (const entry of members) {
					parts.push(`${entry.name} ${entry.version} (License: ${entry.spdx})`)
				}
				parts.push('='.repeat(72), '', text, '')
			}
			this.emitFile({
				type: 'asset',
				fileName: 'main.js.license',
				source: parts.join('\n'),
			})
		},
	}
}

export default defineConfig({
	plugins: [licenseFile()],
	build: {
		emptyOutDir: false,
		lib: {
			entry: 'src/main.js',
			formats: ['iife'],
			name: 'Zirpi',
			fileName: () => 'main.js',
		},
		outDir: 'js',
		// Vite 8 builds with Rolldown; the Rollup spelling of "banner" is
		// dropped by the minifier there, postBanner is written after it.
		rolldownOptions: {
			// @nextcloud/files 4.1 reaches sax (a Node "stream" user) through
			// is-svg, but only from code this bundle never calls: no sax module
			// is in the bundle (see main.js.license). Declaring the import
			// external keeps Vite from warning about a browser stub for it; if
			// the import ever becomes live, the IIFE build warns about the
			// unnamed external global instead.
			external: ['stream'],
			output: {
				assetFileNames: 'main.[ext]',
				postBanner: BANNER,
			},
		},
	},
	test: {
		include: ['tests/frontend/**/*.test.js'],
	},
})
