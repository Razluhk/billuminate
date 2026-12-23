/*!
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

// Nextcloud's JavaScript coding style; the app has no Vue single file
// components and no TypeScript.
import { recommendedJavascript } from '@nextcloud/eslint-config'

export default [
	...recommendedJavascript,
	{
		// The built bundle and the generated translations are not source.
		ignores: ['js/**', 'l10n/**', 'node_modules/**'],
	},
]
