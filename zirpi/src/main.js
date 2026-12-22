/*!
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { getCurrentUser, getRequestToken } from '@nextcloud/auth'
import { emit } from '@nextcloud/event-bus'
import { DefaultType, registerFileAction } from '@nextcloud/files'
import { t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { nodeIsEligible } from './eligibility.js'
import InvoiceViewerComponent from './InvoiceViewerComponent.js'
import { createProber, invoiceMime, P7M_MIME, PDF_MIME, PROBED_MIMES, SHOWN_FORMATS, XML_MIMES } from './probe.js'
import { endpointBase, publicShareToken, sharedFileProbe } from './share.js'
import { fetchTable, saveTable, tableName } from './table.js'

const APP_ID = 'zirpi'

/**
 * A mime type no file has. The Viewer only keeps a handler that owns at least
 * one mime slot, and every real slot we could take is either claimed already
 * (Text app, PDF viewer) or would make us the handler for every XML file,
 * which would hijack the click on files that are no invoice. This slot only
 * makes the handler reachable by id through OCA.Viewer.openWith().
 */
const HANDLER_MIME = 'application/x-zirpi'

/** The drawing of img/app.svg, in the text colour of the menu. */
const ICON = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" fill-rule="evenodd" d="M5.8 2H12a6 6 0 0 1 5.54 3.7L23 8.7l-5 2.5v9a1.8 1.8 0 0 1-1.8 1.8H5.8A1.8 1.8 0 0 1 4 20.2V3.8A1.8 1.8 0 0 1 5.8 2ZM13.6 6.1a1.3 1.3 0 1 0 0 2.6 1.3 1.3 0 0 0 0-2.6ZM7 12.8v1.5h8v-1.5H7Zm0 2.8v1.5h8v-1.5H7Zm0 2.8v1.5h5v-1.5H7Z"/></svg>'

/** A table with a head and two columns, in the text colour of the menu. */
const TABLE_ICON = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" fill-rule="evenodd" d="M5 4h14a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2Zm0 5v3.5h6V9H5Zm8 0v3.5h6V9h-6Zm-8 5.5V18h6v-3.5H5Zm8 0V18h6v-3.5h-6Z"/></svg>'

/** @return {boolean} whether the handler could be registered */
function registerHandler() {
	if (!window.OCA?.Viewer?.registerHandler) {
		return false
	}
	window.OCA.Viewer.registerHandler({
		id: APP_ID,
		group: null,
		mimes: [HANDLER_MIME],
		// Same as the Text viewer: the page is a document, so the modal
		// follows the Nextcloud theme instead of the dark media backdrop.
		theme: 'default',
		component: InvoiceViewerComponent,
	})
	return true
}

if (!registerHandler()) {
	// The Viewer initialises on DOMContentLoaded; if our script runs first we
	// try again once the document is ready.
	document.addEventListener('DOMContentLoaded', registerHandler, { once: true })
}

/**
 * Asks the server which of the files hold an invoice. Resolves only with a
 * real answer; everything else rejects so that the prober does not take it
 * for "no invoice".
 *
 * @param {string[]} ids file ids
 * @return {Promise<object>} {id: format}
 */
async function fetchFormats(ids) {
	const response = await fetch(`${generateUrl(`${endpointBase()}/probe`)}?ids=${ids.join(',')}`, {
		credentials: 'same-origin',
		headers: { requesttoken: getRequestToken() ?? '', Accept: 'application/json' },
	})
	if (!response.ok) {
		throw new Error(`probe answered ${response.status}`)
	}
	const formats = (await response.json())?.formats
	if (formats === null || typeof formats !== 'object') {
		throw new Error('probe answer has no formats')
	}
	return formats
}

// Nodes whose rows must be drawn again, the latest answer per file id. The
// event bus takes one node per event, so the answers of one batch are
// emitted together in one go and Files renders once for all of them.
let redraw = new Map()

const prober = createProber({
	fetchFormats,
	onResult(node, format) {
		const id = String(node.fileid)
		// A later answer of the same file replaces the earlier one, also when
		// it says "no invoice": then the row has nothing new to show.
		if (!SHOWN_FORMATS.includes(format)) {
			redraw.delete(id)
			return
		}
		const first = redraw.size === 0
		redraw.set(id, node)
		if (first) {
			Promise.resolve().then(flushRedraw)
		}
	},
})

/** How long to wait before looking again whether the Viewer was closed. */
const VIEWER_OPEN_RETRY_MS = 500

/**
 * Emits the collected nodes once, so Files redraws their rows together.
 *
 * Not while the Viewer is open: it listens to the same event and, for a file
 * that is not in its own list, replaces the last entry of that list
 * (handleFileUpdated in Nextcloud 33 to 35). The PDF viewer then loses the
 * file it is showing. The rows are behind the Viewer anyway.
 */
function flushRedraw() {
	if (window.OCA?.Viewer?.file || window.OCA?.Viewer?.fileInfo) {
		setTimeout(flushRedraw, VIEWER_OPEN_RETRY_MS)
		return
	}
	const nodes = [...redraw.values()]
	redraw = new Map()
	for (const node of nodes) {
		// A node of a version or type the file no longer has would put that
		// old state back into Files: only the file as it is now is drawn.
		if (!prober.isNewest(node)) {
			continue
		}
		// Lets Files draw the row again; enabled() below then knows the answer.
		emit('files:node:updated', node)
	}
}

// A public link to one file opens it at once: the answer for that file came
// with the page, so the default action below can take it on its first look.
const sharedFile = sharedFileProbe()
if (sharedFile !== null) {
	prober.preset(sharedFile.fileId, sharedFile.format)
}

/**
 * Whether the action applies: one file of the given mime types that the
 * server found an invoice in. The first look at a file only queues the probe.
 *
 * Everything that can be decided here comes before the probe, so that files
 * the server would refuse (no user, trash bin, no read right, encrypted,
 * download forbidden by the share, empty or too large) cost no request.
 *
 * @param {string[]} mimes mime types this action covers
 * @return {function(object): boolean} the enabled() callback
 */
function invoiceEnabled(mimes) {
	return ({ nodes }) => {
		if (nodes?.length !== 1 || nodes[0].type !== 'file' || !mimes.includes(invoiceMime(nodes[0]))) {
			return false
		}
		if (!window.OCA?.Viewer?.openWith) {
			return false
		}
		// Without an account only on a public share link, where the share's
		// token takes the place of the login.
		if ((getCurrentUser() === null && publicShareToken() === null) || !nodeIsEligible(nodes[0])) {
			return false
		}
		const format = prober.formatOf(nodes[0])
		if (format === undefined) {
			prober.request(nodes[0])
			return false
		}
		return SHOWN_FORMATS.includes(format)
	}
}

/**
 * Opens the invoice view for the one selected file.
 *
 * @param {object} context what Files hands to a file action
 * @param {object[]} context.nodes the selected nodes, exactly one here
 * @return {Promise<null>} null: the action reports no success or failure of its own
 */
async function exec({ nodes }) {
	// openWith pins our handler; the file's own mime belongs to others.
	window.OCA.Viewer.openWith(APP_ID, { path: nodes[0].path })
	return null
}

/**
 * XML invoices: the invoice view is the default action. With a negative
 * order it takes the click before the Text app, which claims these mimes;
 * any other XML file keeps opening in the Text app.
 */
registerFileAction({
	id: 'zirpi:view',
	displayName: () => t(APP_ID, 'Show e-invoice'),
	iconSvgInline: () => ICON,
	// The Viewer's own "view" action has order 0, so any negative value wins
	// the click; -100 is what the Files app uses for its open-folder default.
	order: -100,
	default: DefaultType.DEFAULT,
	// A signed invoice (.p7m) opens the same way: no other app shows it.
	enabled: invoiceEnabled([...XML_MIMES, P7M_MIME]),
	exec,
})

/**
 * Hybrid PDFs (ZUGFeRD 2, Factur-X): the click still opens the PDF, which is
 * the human readable original; the invoice view is a second action in the
 * menu so that a PDF keeps opening in the PDF viewer.
 */
registerFileAction({
	id: 'zirpi:view-pdf',
	displayName: () => t(APP_ID, 'Show e-invoice'),
	iconSvgInline: () => ICON,
	// No default here, so the order only places the menu entry: 5 puts it
	// behind Details and Favorite (-50) and the Viewer's own open action (0)
	// but before Rename (10), instead of above everything as -100 did.
	order: 5,
	enabled: invoiceEnabled([PDF_MIME]),
	exec,
})

/**
 * Whether a file may go into a table of invoices: one that holds an invoice,
 * or that nobody has looked into yet. Files draws only the rows on the screen,
 * so "select all" brings files the server was never asked about; it leaves
 * out those that are no invoice.
 *
 * @param {object} node a Files node
 * @return {boolean} false for files that are known not to hold one
 */
function fitsTable(node) {
	if (!PROBED_MIMES.includes(invoiceMime(node)) || !nodeIsEligible(node)) {
		return false
	}
	const format = prober.formatOf(node)
	return format === undefined || SHOWN_FORMATS.includes(format)
}

/**
 * Saves the invoices among the given files as one table.
 *
 * @param {object[]} nodes the selected nodes
 * @return {Promise<boolean>} whether there is a table; Files tells the user
 */
async function exportTable(nodes) {
	const files = nodes.filter(fitsTable)
	try {
		const table = await fetchTable(generateUrl(`${endpointBase()}/table`), files.map((node) => String(node.fileid)))
		if (table === '') {
			return false
		}
		saveTable(tableName(files, t(APP_ID, 'Invoices')), table)
		return true
	} catch (error) {
		// eslint-disable-next-line no-console -- the browser console is where an admin looks
		console.error('zirpi: exporting the invoices failed', error)
		return false
	}
}

/** So many invoices make a selection worth a table; one is exported from its view. */
const MIN_TABLE_INVOICES = 3

/**
 * The data of several invoices as one table (CSV), for a spreadsheet or
 * another program. Offered above the list as soon as three of the selected
 * files are known to hold an invoice, so never in the menu of a single file;
 * not on public share links.
 */
registerFileAction({
	id: 'zirpi:export',
	displayName: () => t(APP_ID, 'Export invoice data (CSV)'),
	iconSvgInline: () => TABLE_ICON,
	order: 6,
	enabled({ nodes }) {
		if (!(nodes?.length >= MIN_TABLE_INVOICES) || getCurrentUser() === null || publicShareToken() !== null) {
			return false
		}
		const files = nodes.filter(fitsTable)
		const unknown = files.filter((node) => prober.formatOf(node) === undefined)
		unknown.forEach((node) => prober.request(node))
		return files.length - unknown.length >= MIN_TABLE_INVOICES
	},
	exec: ({ nodes }) => exportTable(nodes),
	async execBatch({ nodes }) {
		const done = await exportTable(nodes)
		return nodes.map(() => done)
	},
})
