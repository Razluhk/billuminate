/*!
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { copyMethods } from './actions/copy.js'
import { exportMethods } from './actions/export.js'
import { printMethods } from './actions/print.js'
import { actionState, forgetRuns } from './actions/state.js'
import { transferMethods, transferPanel } from './actions/transfer.js'
import { liveRegion, viewerBar } from './bar.js'
import { closeComparison, COMPARE_MIN_WIDTH, foldPdfSidebar, openComparison, startsBesidePdf, viewerCompares } from './compare.js'
import { readShowIds, storeShowIds } from './fieldIds.js'
import { documentPath } from './paths.js'
import { PDF_MIME } from './probe.js'
import { detectTheme, THEME_LIGHT, watchTheme } from './theme.js'

const APP_ID = 'zirpi'

/**
 * The sandbox attribute mirrors the Content-Security-Policy the server sends
 * and must stay in sync with SandboxPolicy::SANDBOX_TOKENS: empty, the
 * invoice page needs no permission at all. allow-scripts and
 * allow-same-origin must never appear here.
 */
export const IFRAME_SANDBOX = ''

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
		mime: {
			type: String,
			default: '',
		},
		// The files the Viewer pages through, as it describes them.
		fileList: {
			type: Array,
			default: () => [],
		},
		// The version of the file as the Viewer lists it; print asks for it.
		etag: {
			type: String,
			default: '',
		},
	},

	data() {
		return {
			// The framed page cannot see Nextcloud's theme variables and gets
			// the answer baked into its URL.
			theme: THEME_LIGHT,
			...actionState(),
			// The ids of the terms next to the labels, for people who work
			// with the standard; the page is rendered again when it changes.
			showIds: readShowIds(),
			// Whether the PDF stands at the left, and whether there is room
			// for it.
			beside: false,
			wide: false,
		}
	},

	computed: {
		documentUrl() {
			try {
				return generateUrl(documentPath(this.fileid, this.theme, this.showIds, undefined, this.etag))
			} catch {
				return null
			}
		},

		/**
		 * A hybrid PDF (ZUGFeRD, Factur-X) can be switched to the PDF it is,
		 * when the Viewer has a handler for PDFs (the PDF viewer app).
		 */
		canShowPdf() {
			return this.mime === PDF_MIME && (globalThis.OCA?.Viewer?.mimetypes ?? []).includes(PDF_MIME)
		},

		/** The file as the Viewer describes it, to open it again. */
		fileInfo() {
			return (this.fileList ?? []).find((file) => String(file?.fileid) === String(this.fileid)) ?? null
		},

		/** Whether the PDF can be shown beside the invoice. */
		canCompare() {
			return this.canShowPdf && this.wide && this.fileInfo !== null && viewerCompares()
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
		this.beside = startsBesidePdf(this.fileid)
	},

	mounted() {
		this.wideQuery = globalThis.matchMedia?.(`(min-width: ${COMPARE_MIN_WIDTH}px)`) ?? null
		this.wide = this.wideQuery?.matches ?? false
		this.onWide = (event) => {
			this.wide = event.matches
		}
		this.wideQuery?.addEventListener('change', this.onWide)
		// The Viewer's own action pushes a history entry and closes the Viewer
		// when it is popped. Without that, the browser's back button would
		// change the folder behind an open invoice. The view listens for as
		// long as it is there, however it was opened: from the file list,
		// beside the PDF, or back from there.
		this.onPopState = () => globalThis.OCA?.Viewer?.close()
		globalThis.addEventListener?.('popstate', this.onPopState)
		if (this.beside) {
			this.onPdfStart = (event) => {
				foldPdfSidebar(event)
				// The PDF viewer takes the focus when it comes up. It goes back
				// to the button the reader has just pressed.
				this.$el?.querySelector?.('.erechnung-viewer__compare')?.focus()
			}
			document.addEventListener('webviewerloaded', this.onPdfStart)
		}
		if (this.documentUrl === null) {
			// Nothing will load, so there is nothing to wait for.
			this.reportReady()
		}
		// The frame learns about another palette through its URL and loads the
		// page again.
		this.stopWatchingTheme = watchTheme(() => {
			this.theme = detectTheme()
		})
	},

	beforeDestroy() {
		// A print still loading belongs to a viewer that is gone.
		forgetRuns(this)
		this.wideQuery?.removeEventListener('change', this.onWide)
		globalThis.removeEventListener?.('popstate', this.onPopState)
		if (this.onPdfStart) {
			document.removeEventListener('webviewerloaded', this.onPdfStart)
		}
		this.stopWatchingTheme?.()
	},

	watch: {
		// The Viewer reuses a mounted instance when paging to the next file.
		// A page that can be framed reports ready when its frame has loaded.
		fileid() {
			// A notice or a running print belongs to the file before.
			forgetRuns(this)
			if (this.documentUrl === null) {
				this.reportReady()
			}
		},

		// The same file in a new version: the frame loads it, and neither a
		// print nor a text of the version before goes on.
		etag() {
			forgetRuns(this)
		},
	},

	methods: {
		...copyMethods,
		...exportMethods,
		...printMethods,
		...transferMethods,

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
			this.loadTransfers()
		},

		/**
		 * Lets the Viewer show its error view instead of an endless spinner.
		 *
		 * @param {Event} event the error event of the frame
		 */
		onFrameError(event) {
			this.$emit('error', event)
		},

		/** Shows or hides the field numbers and remembers the choice. */
		onToggleIds() {
			this.showIds = !this.showIds
			storeShowIds(this.showIds)
		},

		/**
		 * Shows the original document: the same file opened again without
		 * naming a handler, so the Viewer takes its PDF handler. The Viewer
		 * does not react to the path it already shows, so it is closed first
		 * and the file opened afresh once the close has gone through
		 * (measured in Nextcloud 35: open() alone leaves the invoice view).
		 */
		onShowPdf() {
			const viewer = globalThis.OCA?.Viewer
			if (!viewer) {
				return
			}
			const path = this.filename
			viewer.close()
			setTimeout(() => viewer.open({ path }), 0)
		},

		/** Opens the PDF beside the invoice, or leaves that view. */
		onCompare() {
			if (this.beside) {
				closeComparison(this.fileInfo ?? { filename: this.filename })
			} else {
				openComparison(this.fileInfo)
			}
		},
	},

	render(h) {
		if (this.documentUrl === null) {
			return h('div', { class: 'erechnung-viewer' }, [
				h('p', { class: 'erechnung-viewer__notice' }, t(APP_ID, 'This file cannot be displayed.')),
			])
		}
		const panel = transferPanel(this, h)
		return h('div', { class: ['erechnung-viewer', this.beside ? 'erechnung-viewer--beside' : '', panel ? 'erechnung-viewer--paying' : ''].filter(Boolean).join(' ') }, [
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
			viewerBar(this, h),
			liveRegion(this, h),
			// After the button that opens it, for the keyboard; the stylesheet
			// puts it beside the invoice. The frame must not move: it would load again.
			panel,
		])
	},
}
