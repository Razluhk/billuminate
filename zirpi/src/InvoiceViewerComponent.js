/*!
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { closeComparison, COMPARE_MIN_WIDTH, foldPdfSidebar, openComparison, startsBesidePdf, viewerCompares } from './compare.js'
import { copyWhenReady, fetchAnswer, fetchSummary } from './copy.js'
import { printInvoice } from './print.js'
import { PDF_MIME } from './probe.js'
import { endpointBase, publicShareToken } from './share.js'
import { saveTable, tableName } from './table.js'
import { detectTheme, THEME_LIGHT, watchSystemTheme } from './theme.js'
import { noTransfers, transferButton, transferPanel, usableTransfers } from './transfer.js'

const APP_ID = 'zirpi'

/**
 * The sandbox attribute mirrors the Content-Security-Policy the server sends
 * and must stay in sync with SandboxPolicy::SANDBOX_TOKENS: empty, the
 * invoice page needs no permission at all. allow-scripts and
 * allow-same-origin must never appear here.
 */
export const IFRAME_SANDBOX = ''

/** Where the choice "show field numbers" is kept, in this browser only. */
export const FIELD_IDS_KEY = `${APP_ID}.showFieldIds`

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

/** How long "Copied" stays. */
const COPIED_MS = 4000

/**
 * Drops a running copy and what the last one said.
 *
 * @param {object} view the viewer component
 */
function resetCopy(view) {
	view.copyRun += 1
	view.copyState = ''
	view.copyText = ''
	view.copyLabel = ''
	view.transferSaid = ''
	clearTimeout(view.copyTimer)
}

/**
 * Drops a running print or copy, what they said, and the transfers: they
 * belong to the file, or the version of it, that was shown before.
 *
 * @param {object} view the viewer component
 */
function forgetRuns(view) {
	view.printRun += 1
	view.printing = false
	view.printFailed = false
	view.printRefused = false
	view.printChanged = false
	resetCopy(view)
	view.transfersOf = ''
	Object.assign(view, noTransfers())
}

/**
 * Closes the text to copy by hand; the keyboard goes back to the button, or
 * to the rows of the transfer when it was one of those.
 *
 * @param {object} view the viewer component
 */
function closeManualCopy(view) {
	const button = view.copyLabel ? '.erechnung-viewer__row' : '.erechnung-viewer__copy'
	resetCopy(view)
	view.$nextTick?.(() => view.$el?.querySelector?.(button)?.focus())
}

/**
 * What the copy button has to say, if anything.
 *
 * @param {object} view the viewer component
 * @param {function(string, object, (string|Array)): object} h the render function
 * @return {object|null} a line above the buttons
 */
function copyNotice(view, h) {
	const name = 'erechnung-viewer__bar-notice'
	switch (view.copyState) {
		case 'copied':
			// Read out by the live region below, which is there before the text is.
			return h('span', { class: `${name} ${name}--done`, attrs: { 'aria-hidden': 'true' } }, t(APP_ID, 'Copied'))
		case 'manual':
			return h('div', { class: `${name} ${name}--plain` }, [
				h('span', { attrs: { role: 'status' } }, t(APP_ID, 'The browser does not allow copying here. Copy the text yourself:')),
				h('textarea', {
					class: 'erechnung-viewer__copy-text',
					attrs: { readonly: true, rows: Math.min(6, view.copyText.split('\n').length), 'aria-label': view.copyLabel || t(APP_ID, 'Summary') },
					domProps: { value: view.copyText },
				}),
				// Large text leaves little room: the reader closes it when done.
				h('button', {
					class: 'erechnung-viewer__copy-close',
					attrs: { type: 'button' },
					on: { click: () => closeManualCopy(view) },
				}, t(APP_ID, 'Close')),
			])
		case 'changed':
			return h('span', { class: name, attrs: { role: 'status' } }, t(APP_ID, 'The file has changed since it was opened. Open it again to copy its summary.'))
		case 'refused':
			return h('span', { class: name, attrs: { role: 'status' } }, t(APP_ID, 'This file cannot be displayed.'))
		case 'failed':
			return h('span', { class: name, attrs: { role: 'status' } }, t(APP_ID, 'Copying did not work. Please try again.'))
		case 'export-changed':
			return h('span', { class: name, attrs: { role: 'status' } }, t(APP_ID, 'The file has changed since it was opened. Open it again to export its data.'))
		case 'export-failed':
			return h('span', { class: name, attrs: { role: 'status' } }, t(APP_ID, 'The export did not work. Please try again.'))
		default:
			return null
	}
}

/**
 * The browser's localStorage. Reading the property itself throws a
 * SecurityError when the browser refuses storage, so it is only ever read
 * inside the try of its callers.
 *
 * @param {Storage|undefined} storage the storage a caller passed
 * @return {Storage|undefined} that storage, or localStorage without one
 */
function storageOf(storage) {
	return storage === undefined ? globalThis.localStorage : storage
}

/**
 * @param {Storage|undefined} [storage] where the choice is kept; localStorage without one
 * @return {boolean} the stored choice; false when there is none or no storage
 */
export function readShowIds(storage) {
	try {
		return storageOf(storage)?.getItem(FIELD_IDS_KEY) === '1'
	} catch {
		return false
	}
}

/**
 * @param {boolean} showIds the choice to keep
 * @param {Storage|undefined} [storage] where to keep it; localStorage without one
 */
export function storeShowIds(showIds, storage) {
	try {
		storageOf(storage)?.setItem(FIELD_IDS_KEY, showIds ? '1' : '0')
	} catch {
		// A browser without storage only forgets the choice.
	}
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
			// The print button: busy while the page is fetched, and a short
			// notice when that failed, or when the server refused the file.
			printing: false,
			printFailed: false,
			printRefused: false,
			printChanged: false,
			// Counts print requests and file changes: an answer that belongs
			// to an earlier one is dropped.
			printRun: 0,
			// The copy button: '', busy, copied, manual (the reader copies the
			// text below by hand), failed, changed or refused; the export
			// button says export-failed or export-changed here. copyRun works
			// like printRun.
			copyState: '',
			copyText: '',
			copyRun: 0,
			// What the text to copy by hand is, when it is not the summary.
			copyLabel: '',
			// The panel that copies the fields of a transfer, and the file and
			// version the server was last asked about.
			...noTransfers(),
			transfersOf: '',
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
		// A print still loading belongs to a viewer that is gone.
		this.printRun += 1
		resetCopy(this)
		this.wideQuery?.removeEventListener('change', this.onWide)
		globalThis.removeEventListener?.('popstate', this.onPopState)
		if (this.onPdfStart) {
			document.removeEventListener('webviewerloaded', this.onPdfStart)
		}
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
		 * Asks which transfers the invoice asks for, once per file and version
		 * and after the page, which matters more. Without an answer there is
		 * no button; the page has the same values.
		 */
		async loadTransfers() {
			try {
				const path = summaryPath(this.fileid, this.etag)
				if (this.transfersOf === path) {
					return
				}
				this.transfersOf = path
				const { transfers } = await fetchAnswer(generateUrl(path))
				if (this.transfersOf === path) {
					this.transfers = usableTransfers(transfers)
				}
			} catch (error) {
				// A file that cannot be shown says so on its page.
				if (!error?.refusal) {
					// eslint-disable-next-line no-console -- the browser console is where an admin looks
					console.error('zirpi: asking for the transfer failed', error)
				}
			}
		},

		/** Opens or closes the panel; it starts without ticks. */
		onTransfer() {
			resetCopy(this)
			this.transferCopied = []
			this.transferOpen = !this.transferOpen
		},

		/** @return {number} the run of a copy that starts now and ends any other */
		startCopy() {
			resetCopy(this)
			this.printFailed = false
			return this.copyRun
		},

		/**
		 * Where the browser does not allow copying: the text to select.
		 *
		 * @param {string} text what to copy
		 * @param {string} [label] what it is, when it is not the summary
		 */
		copyByHand(text, label = '') {
			this.copyText = text
			this.copyLabel = label
			this.copyState = 'manual'
			this.$nextTick?.(() => {
				const field = this.$el?.querySelector?.('.erechnung-viewer__copy-text')
				field?.focus()
				field?.select()
			})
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

		/**
		 * Copies the invoice as a few lines of text. The server writes them,
		 * from the same data and under the same rules as the page. Nothing may
		 * be awaited before copyWhenReady(), or the click is lost.
		 */
		async onCopy() {
			if (this.copyState === 'busy') {
				return
			}
			const run = this.startCopy()
			this.copyState = 'busy'
			try {
				const text = fetchSummary(generateUrl(summaryPath(this.fileid, this.etag)))
				const copied = await copyWhenReady(text, { isCurrent: () => run === this.copyRun })
				if (run !== this.copyRun) {
					return
				}
				if (copied) {
					this.copyState = 'copied'
					this.copyTimer = setTimeout(() => resetCopy(this), COPIED_MS)
					return
				}
				this.copyByHand(await text)
			} catch (error) {
				if (run !== this.copyRun) {
					return
				}
				this.copyState = error?.refusal === 'changed' ? 'changed' : error?.refusal ? 'refused' : 'failed'
				// eslint-disable-next-line no-console -- the browser console is where an admin looks
				console.error('zirpi: copying the summary failed', error)
			}
		},

		/**
		 * Saves the data of the invoice as a table (CSV), under the same rules
		 * as the page and in the version that is shown.
		 */
		async onExport() {
			if (this.copyState === 'busy') {
				return
			}
			const run = this.startCopy()
			this.copyState = 'busy'
			try {
				const { table } = await fetchAnswer(generateUrl(summaryPath(this.fileid, this.etag)))
				if (run !== this.copyRun) {
					return
				}
				if (typeof table !== 'string' || table === '') {
					throw new Error('summary answer has no table')
				}
				saveTable(tableName([{ basename: this.basename || this.filename.split('/').pop() }], ''), table)
				resetCopy(this)
			} catch (error) {
				if (run !== this.copyRun) {
					return
				}
				this.copyState = error?.refusal === 'changed' ? 'export-changed' : error?.refusal ? 'refused' : 'export-failed'
				// eslint-disable-next-line no-console -- the browser console is where an admin looks
				console.error('zirpi: exporting the invoice failed', error)
			}
		},

		/** Opens the PDF beside the invoice, or leaves that view. */
		onCompare() {
			if (this.beside) {
				closeComparison(this.fileInfo ?? { filename: this.filename })
			} else {
				openComparison(this.fileInfo)
			}
		},

		/** Prints the invoice page; print always uses the light palette. */
		async onPrint() {
			if (this.printing) {
				return
			}
			resetCopy(this)
			const run = ++this.printRun
			this.printing = true
			this.printFailed = false
			this.printRefused = false
			this.printChanged = false
			try {
				await printInvoice(generateUrl(documentPath(this.fileid, THEME_LIGHT, this.showIds, undefined, this.etag)), {
					isCurrent: () => run === this.printRun,
				})
			} catch (error) {
				if (run !== this.printRun) {
					return
				}
				this.printFailed = true
				this.printChanged = error?.refusal === 'changed'
				this.printRefused = Boolean(error?.refusal) && !this.printChanged
				// eslint-disable-next-line no-console -- the browser console is where an admin looks
				console.error('zirpi: printing failed', error)
			} finally {
				if (run === this.printRun) {
					this.printing = false
				}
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
			// Actions below the invoice, like the buttons of a dialog: the
			// keyboard reaches them after the frame, in the order they are seen.
			h('div', { class: 'erechnung-viewer__bar' }, [
				this.printFailed
					? h('span', { class: 'erechnung-viewer__bar-notice', attrs: { role: 'status' } }, this.printChanged
							? t(APP_ID, 'The file has changed since it was opened. Open it again to print it.')
							: this.printRefused
								? t(APP_ID, 'This file cannot be displayed.')
								: t(APP_ID, 'Printing did not work. Please try again.'))
					: null,
				copyNotice(this, h),
				this.beside
					? h('p', { class: 'erechnung-viewer__beside-note' }, t(APP_ID, 'Original PDF and invoice data, not checked against each other.'))
					: null,
				this.beside || this.canCompare
					? h('button', {
							class: 'erechnung-viewer__compare',
							attrs: { type: 'button' },
							on: { click: this.onCompare },
						}, this.beside ? t(APP_ID, 'Invoice only') : t(APP_ID, 'Compare with PDF'))
					: null,
				this.canShowPdf && !this.beside
					? h('button', {
							class: 'erechnung-viewer__pdf',
							attrs: { type: 'button' },
							on: { click: this.onShowPdf },
						}, t(APP_ID, 'Original PDF'))
					: null,
				transferButton(this, h),
				h('button', {
					class: 'erechnung-viewer__ids',
					// A name of its own; the tooltip says what it shows.
					attrs: { type: 'button', 'aria-pressed': this.showIds ? 'true' : 'false', title: t(APP_ID, 'Shows the number of the European standard beside every field.') },
					on: { click: this.onToggleIds },
				}, t(APP_ID, 'X-ray')),
				h('button', {
					class: 'erechnung-viewer__copy',
					// A phone has room for the short word only; the name stays whole.
					attrs: { type: 'button', disabled: this.copyState === 'busy', 'aria-label': t(APP_ID, 'Copy summary') },
					on: { click: this.onCopy },
				}, [
					h('span', { class: 'erechnung-viewer__long' }, t(APP_ID, 'Copy summary')),
					h('span', { class: 'erechnung-viewer__short' }, t(APP_ID, 'Copy')),
				]),
				h('button', {
					class: 'erechnung-viewer__export',
					attrs: { type: 'button', disabled: this.copyState === 'busy', 'aria-label': t(APP_ID, 'Export CSV'), title: t(APP_ID, 'Saves the invoice data as a table for a spreadsheet.') },
					on: { click: this.onExport },
				}, [
					h('span', { class: 'erechnung-viewer__long' }, t(APP_ID, 'Export CSV')),
					h('span', { class: 'erechnung-viewer__short' }, 'CSV'),
				]),
				h('button', {
					class: 'erechnung-viewer__print',
					attrs: { type: 'button', disabled: this.printing },
					on: { click: this.onPrint },
				// Beside the PDF, whose viewer prints too, it says what it prints.
				}, this.beside ? t(APP_ID, 'Print invoice data') : t(APP_ID, 'Print')),
			]),
			h('span', { class: 'erechnung-viewer__live', attrs: { role: 'status' } }, this.copyState === 'copied' ? t(APP_ID, 'Copied') : (this.transferSaid ?? '')),
			// After the button that opens it, for the keyboard; the stylesheet
			// puts it beside the invoice. The frame must not move: it would load again.
			panel,
		])
	},
}
