/*!
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/** XML mime types; for these the invoice view is the default click. */
export const XML_MIMES = ['application/xml', 'text/xml']

/** PDF stays a PDF on click: a PDF keeps opening in the PDF viewer, the invoice view is an additional action. */
export const PDF_MIME = 'application/pdf'

/**
 * Signed invoices (.p7m). Nextcloud stores them as application/octet-stream;
 * invoiceMime() decides by the name, as InvoiceSource::mimeOf() does.
 */
export const P7M_MIME = 'application/pkcs7-mime'

/** Mime types Files may hand us that can hold an e-invoice. */
export const PROBED_MIMES = [...XML_MIMES, PDF_MIME, P7M_MIME]

/**
 * Probe answers that get the "show e-invoice" action. ZUGFeRD 1.0 is among
 * them on purpose: the page then says plainly that the format is not
 * supported, instead of the file silently opening as plain XML or PDF.
 */
export const SHOWN_FORMATS = ['ubl-invoice', 'ubl-creditnote', 'cii', 'zugferd1', 'fatturapa', 'ksef', 'ebinterface', 'facturae']

/**
 * The server's answer for a file it could not look into right now
 * (DocumentPages::PROBE_LATER). It is no verdict about the file.
 */
export const PROBE_LATER = 'later'

/** The server's limit per probe request (DocumentController::MAX_PROBE_IDS). */
export const MAX_PROBE_IDS = 100

/**
 * Size limits of the server (XmlLoader::MAX_XML_BYTES, PdfExtractor::MAX_PDF_BYTES).
 * A larger file is refused there anyway, so asking about it only costs a
 * request. This is the one place in the frontend that knows the numbers.
 */
export const MAX_XML_BYTES = 20 * 1024 * 1024
export const MAX_PDF_BYTES = 50 * 1024 * 1024

/** Milliseconds to collect rows into one probe request while Files scrolls. */
export const PROBE_DELAY_MS = 200

/** Milliseconds after a failed probe request before the same file may be asked about again. */
export const PROBE_RETRY_MS = 45000

/**
 * @param {string} mime mime type of a file
 * @return {number} the server's size limit for that kind of file
 */
export function maxBytesFor(mime) {
	return mime === PDF_MIME ? MAX_PDF_BYTES : MAX_XML_BYTES
}

/**
 * Whether the size of a node is worth a probe request: empty files hold no
 * invoice and files over the server limit are refused there. A node without
 * a known size is left to the server.
 *
 * @param {object} node a Files node
 * @return {boolean} false if the server could only say no
 */
export function sizeIsProbable(node) {
	const size = node?.size
	if (typeof size !== 'number' || !Number.isFinite(size)) {
		return true
	}
	return size > 0 && size <= maxBytesFor(invoiceMime(node))
}

/**
 * Cache key of a Files node: id, version and the type the file is read as,
 * so an edited file is asked about again, and so is a renamed one whose new
 * name changes the type (.p7m to .xsig) while Nextcloud keeps its etag.
 *
 * @param {object} node a Files node
 * @return {string|null} null for nodes without an id
 */
export function probeKey(node) {
	const id = node?.fileid
	if (id === undefined || id === null) {
		return null
	}
	const version = node?.attributes?.etag ?? node?.mtime?.getTime?.() ?? ''
	return `${id}:${version}:${invoiceMime(node) ?? ''}`
}

/**
 * Remembers which files hold an invoice and asks the server in batches.
 *
 * File actions decide synchronously, but whether an XML or PDF file is an
 * invoice is only known after looking inside it. So the first time a node is
 * seen the action stays hidden and the node is queued; the answer comes back
 * a moment later and onResult() lets Files draw the row again, now with the
 * action.
 *
 * Only a real answer of the server is remembered. A request that failed
 * (network, session, 5xx, rate limit) says nothing about the files: they are
 * not stored as "no invoice", only the time of the failure is, and the same
 * file may be asked about again after retryAfter milliseconds.
 *
 * @param {object} options what to call and how long to wait
 * @param {function(string[]): Promise<object>} options.fetchFormats ids => {id: format}; must reject when the request failed
 * @param {function(object, string): void} options.onResult called per node with its format
 * @param {number} [options.delay] milliseconds to collect a batch
 * @param {number} [options.retryAfter] milliseconds before a failed file is asked about again
 * @return {{formatOf: function(object): (string|undefined), request: function(object): void, isNewest: function(object): boolean}}
 */
export function createProber({ fetchFormats, onResult, delay = PROBE_DELAY_MS, retryAfter = PROBE_RETRY_MS }) {
	const formats = new Map()
	const failedAt = new Map()
	// Answers the server gave with the page, by file id, used once each.
	const presets = new Map()
	// Nodes waiting for or inside a request, by probe key. Files calls
	// request() again on every redraw until the answer is in, so the node
	// kept here is the freshest one Files has shown us.
	const outstanding = new Map()
	// Newest key per file id, to drop answers for a version that is gone.
	const newestKey = new Map()
	const pending = new Set()
	// Keys inside the running request, and those of them whose file took
	// another type or version meanwhile: nobody knows which of the two the
	// server looked at, so their answer is worth nothing.
	const inFlight = new Set()
	const outdated = new Set()
	let timer = null
	let chain = Promise.resolve()

	/**
	 * Notes under which key Files shows a file now.
	 *
	 * @param {object} node a Files node
	 * @param {string} key its probe key
	 */
	const noteNewest = (node, key) => {
		const id = String(node.fileid)
		const before = newestKey.get(id)
		if (before !== undefined && before !== key && inFlight.has(before)) {
			outdated.add(before)
		}
		newestKey.set(id, key)
	}

	const runBatch = async () => {
		// The server answers for a file as it is now, by id. Only the newest
		// key of a file is asked about: an older one (a type the file had
		// before a rename) would store that answer under the wrong type, and
		// the id would go out twice.
		const batch = [...pending].filter((key) => {
			const node = outstanding.get(key)
			if (node !== undefined && newestKey.get(String(node.fileid)) === key) {
				return true
			}
			outstanding.delete(key)
			return false
		})
		pending.clear()
		for (let i = 0; i < batch.length; i += MAX_PROBE_IDS) {
			const chunk = batch.slice(i, i + MAX_PROBE_IDS)
			let answer
			chunk.forEach((key) => inFlight.add(key))
			try {
				answer = await fetchFormats(chunk.map((key) => String(outstanding.get(key).fileid)))
				if (answer === null || typeof answer !== 'object') {
					throw new Error('probe answer is not an object')
				}
			} catch {
				// The server did not answer: remember when, but not a verdict.
				// The rest of the batch is not sent into the same trouble.
				const now = Date.now()
				for (const key of batch.slice(i)) {
					failedAt.set(key, now)
					outstanding.delete(key)
					inFlight.delete(key)
					outdated.delete(key)
				}
				return
			}
			for (const key of chunk) {
				const node = outstanding.get(key)
				const id = String(node.fileid)
				inFlight.delete(key)
				if (outdated.delete(key) || newestKey.get(id) !== key) {
					if (newestKey.get(id) === key) {
						// Renamed and back again: asked once more.
						pending.add(key)
					} else {
						outstanding.delete(key)
					}
					continue
				}
				outstanding.delete(key)
				if (answer[id] === PROBE_LATER) {
					// The server could not read this file just now: like a
					// failed request, but for this one file only.
					failedAt.set(key, Date.now())
					continue
				}
				const format = typeof answer[id] === 'string' ? answer[id] : 'none'
				formats.set(key, format)
				failedAt.delete(key)
				try {
					onResult(node, format)
				} catch (error) {
					// A failing listener must not leave the rest of the
					// batch in limbo.
					// eslint-disable-next-line no-console -- the browser console is where an admin looks
					console.error('waxbill: probe listener failed', error)
				}
			}
		}
	}

	/** Plans a batch for what is pending, unless one is planned already. */
	const plan = () => {
		if (timer !== null) {
			return
		}
		timer = setTimeout(() => {
			timer = null
			// At most one probe request in flight: the next batch waits for the
			// previous one, whatever Files does in the meantime.
			chain = chain.then(runBatch).catch((error) => {
				// eslint-disable-next-line no-console -- the browser console is where an admin looks
				console.error('waxbill: probe batch failed', error)
			}).then(() => {
				// A file the batch put back, to be asked about once more.
				if (pending.size > 0) {
					plan()
				}
			})
		}, delay)
	}

	return {
		formatOf(node) {
			const key = probeKey(node)
			if (key === null) {
				return undefined
			}
			const id = String(node.fileid)
			noteNewest(node, key)
			if (!formats.has(key) && presets.has(id)) {
				formats.set(key, presets.get(id))
				presets.delete(id)
			}
			return formats.get(key)
		},

		/**
		 * An answer the server already gave for a file, with the page: the
		 * file of a public link to one file, which the page opens at once.
		 *
		 * @param {string} fileId the file
		 * @param {string} format its format, as the probe endpoint names it
		 */
		preset(fileId, format) {
			presets.set(String(fileId), format)
		},

		/**
		 * Whether a node is the file as Files shows it now: same version and
		 * same type. A row is drawn again only from such a node.
		 *
		 * @param {object} node a Files node
		 * @return {boolean} false for a node of a version or type that is gone
		 */
		isNewest(node) {
			const key = probeKey(node)
			return key !== null && newestKey.get(String(node.fileid)) === key
		},

		request(node) {
			const key = probeKey(node)
			if (key === null) {
				return
			}
			noteNewest(node, key)
			if (formats.has(key)) {
				return
			}
			if (outstanding.has(key)) {
				outstanding.set(key, node)
				return
			}
			const failed = failedAt.get(key)
			if (failed !== undefined && Date.now() - failed < retryAfter) {
				return
			}
			outstanding.set(key, node)
			pending.add(key)
			plan()
		},
	}
}

/**
 * The mime type the app works with: P7M_MIME for a .p7m file stored as
 * octet-stream (or already as pkcs7-mime), the node's own otherwise.
 *
 * @param {object} node a Files node
 * @return {string} the mime type
 */
export function invoiceMime(node) {
	const name = String(node?.basename ?? '').toLowerCase()
	const signed = name.endsWith('.p7m') && ['application/octet-stream', P7M_MIME].includes(node?.mime)
	if (signed) {
		return P7M_MIME
	}
	// A signed Facturae (.xsig) is XML that Nextcloud stores as octet-stream.
	return name.endsWith('.xsig') && node?.mime === 'application/octet-stream' ? XML_MIMES[0] : node?.mime
}
