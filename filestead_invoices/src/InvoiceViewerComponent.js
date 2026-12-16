/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'

import { printInvoice } from './print.js'
import { THEME_LIGHT, detectTheme, watchSystemTheme } from './theme.js'

const APP_ID = 'filestead_invoices'

/**
 * The sandbox attribute mirrors the Content-Security-Policy the server sends
 * and must stay in sync with SandboxPolicy::SANDBOX_TOKENS: empty, the
 * invoice page needs no permission at all. allow-scripts and
 * allow-same-origin must never appear here.
 */
export const IFRAME_SANDBOX = ''

/**
 * @param {number|string} fileId the file to show
 * @param {string} theme light or dark
 * @return {string} path of the invoice page below the Nextcloud root
 */
export function documentPath(fileId, theme) {
	const id = String(fileId ?? '')
	if (!/^[1-9][0-9]*$/.test(id)) {
		throw new Error('invalid file id')
	}
	return `/apps/${APP_ID}/document/${id}?theme=${encodeURIComponent(theme)}`
}

/**
 * Viewer handler component: one sandboxed frame with the invoice page the
 * server renders. Written with a Vue 2 style render(h), because that is what
 * the Viewer app of Nextcloud 33 mounts it with.
 */
export default {
	name: 'InvoiceViewerComponent',

	props: {
		fileid: {
			type: [Number, String],
			default: null,
		},
		filename: {
			type: String,
			default: '',
		},
		basename: {
			type: String,
			default: '',
		},
	},

	data() {
		return {
			// The framed page cannot see Nextcloud's theme variables and gets
			// the answer baked into its URL.
			theme: THEME_LIGHT,
			// The print button: busy while the page is fetched, and a short
			// notice when that failed.
			printing: false,
			printFailed: false,
		}
	},

	computed: {
		documentUrl() {
			try {
				return generateUrl(documentPath(this.fileid, this.theme))
			} catch (error) {
				return null
			}
		},

		frameTitle() {
			// The title is an attribute, which Vue sets as plain text. t() would
			// escape the name for HTML on top of that and a screen reader would
			// read "&amp;" for an ampersand.
			return t(APP_ID, 'E-invoice {name}', { name: this.basename || this.filename }, undefined, { escape: false, sanitize: false })
		},
	},

	created() {
		this.theme = detectTheme()
	},

	mounted() {
		if (this.documentUrl === null) {
			// Nothing will load, so there is nothing to wait for.
			this.reportReady()
		}
		// Nextcloud switches its palette in place; the frame learns about it
		// through its URL and reloads with the other palette.
		if (typeof MutationObserver === 'function' && document?.documentElement) {
			this.themeObserver = new MutationObserver(() => {
				const theme = detectTheme()
				if (theme !== this.theme) {
					this.theme = theme
				}
			})
			for (const target of [document.documentElement, document.body]) {
				if (target) {
					this.themeObserver.observe(target, {
						attributes: true,
						attributeFilter: [
							'class',
							'style',
							'data-themes',
							'data-theme-default',
							'data-theme-dark',
							'data-theme-light',
							'data-theme-dark-highcontrast',
							'data-theme-light-highcontrast',
						],
					})
				}
			}
		}
		// "Follow the system" changes the CSS variables without touching the DOM.
		this.stopWatchingSystemTheme = watchSystemTheme(() => {
			const theme = detectTheme()
			if (theme !== this.theme) {
				this.theme = theme
			}
		})
	},

	beforeDestroy() {
		if (this.themeObserver) {
			this.themeObserver.disconnect()
			this.themeObserver = null
		}
		if (this.stopWatchingSystemTheme) {
			this.stopWatchingSystemTheme()
			this.stopWatchingSystemTheme = null
		}
	},

	watch: {
		// The Viewer reuses a mounted instance when paging to the next file.
		// A page that can be framed reports ready when its frame has loaded.
		fileid() {
			if (this.documentUrl === null) {
				this.reportReady()
			}
		},
	},

	methods: {
		/**
		 * The Viewer keeps its spinner until the handler reports ready;
		 * doneLoading() comes from the mixin the Viewer injects.
		 */
		reportReady() {
			if (typeof this.doneLoading === 'function') {
				this.doneLoading()
				return
			}
			this.$emit('update:loaded', true)
		},

		/** The frame has its page: now the spinner of the Viewer may go. */
		onFrameLoad() {
			this.reportReady()
		},

		/** Lets the Viewer show its error view instead of an endless spinner. */
		onFrameError(event) {
			this.$emit('error', event)
		},

		/** Prints the invoice page; print always uses the light palette. */
		async onPrint() {
			if (this.printing) {
				return
			}
			this.printing = true
			this.printFailed = false
			try {
				await printInvoice(generateUrl(documentPath(this.fileid, THEME_LIGHT)))
			} catch (error) {
				this.printFailed = true
				console.error('filestead_invoices: printing failed', error)
			} finally {
				this.printing = false
			}
		},
	},

	render(h) {
		if (this.documentUrl === null) {
			return h('div', { class: 'erechnung-viewer' }, [
				h('p', { class: 'erechnung-viewer__notice' }, t(APP_ID, 'This file cannot be displayed.')),
			])
		}
		return h('div', { class: 'erechnung-viewer' }, [
			h('iframe', {
				key: this.documentUrl,
				class: 'erechnung-viewer__frame',
				attrs: {
					src: this.documentUrl,
					sandbox: IFRAME_SANDBOX,
					referrerpolicy: 'no-referrer',
					title: this.frameTitle,
					// Makes the frame a stop of the modal's focus trap, so
					// the keyboard can reach the invoice (and leave it again).
					tabindex: '0',
				},
				on: {
					load: this.onFrameLoad,
					error: this.onFrameError,
				},
			}),
			// Actions below the invoice, like the buttons of a dialog: the
			// keyboard reaches them after the frame, in the order they are seen.
			h('div', { class: 'erechnung-viewer__bar' }, [
				this.printFailed
					? h('span', { class: 'erechnung-viewer__bar-notice', attrs: { role: 'status' } }, t(APP_ID, 'Printing did not work. Please try again.'))
					: null,
				h('button', {
					class: 'erechnung-viewer__print',
					attrs: { type: 'button', disabled: this.printing },
					on: { click: this.onPrint },
				}, t(APP_ID, 'Print')),
			]),
		])
	},
}
