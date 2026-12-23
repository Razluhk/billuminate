/*!
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/** The server's limit per request (DocumentController::MAX_TABLE_IDS). */
export const MAX_TABLE_IDS = 20

/**
 * The server takes a number of requests per minute (UserRateLimit of
 * DocumentController::table()) and answers 429 beyond it. Waiting this long
 * and this often outlasts that minute.
 */
export const WAIT_MS = 10000
export const MAX_WAITS = 8

/**
 * Sends one request, again after a pause while the server is asked too often.
 *
 * @param {function(): Promise<Response>} send the request
 * @param {function(number): Promise<void>} wait the pause
 * @return {Promise<Response>} the first answer that is not 429, or the last one
 */
async function patiently(send, wait) {
	let response = await send()
	for (let i = 0; response.status === 429 && i < MAX_WAITS; i++) {
		await wait(WAIT_MS)
		response = await send()
	}
	return response
}

/**
 * Asks the server for invoices as a table (CSV), as many requests one after
 * the other as it takes. All or nothing: a table that lacks a part of the
 * selection without saying so would be worse than none. Being asked to wait
 * is no failure: what is there already is kept.
 *
 * @param {string} url the endpoint of the table
 * @param {string[]} ids file ids, in the order of the lines
 * @param {object} [env] for tests
 * @param {function(string, object): Promise<Response>} [env.fetchImpl] fetch
 * @param {string} [env.token] the request token, see fetchAnswer()
 * @param {function(object, number): void} [env.onPart] told every answer and how many files are done
 * @param {function(number): Promise<void>} [env.wait] the pause, for tests
 * @return {Promise<string>} the table, '' when none of the files holds an
 *         invoice; rejects when a request fails
 */
export async function fetchTable(url, ids, { fetchImpl = globalThis.fetch, token = globalThis.document?.head?.dataset?.requesttoken ?? '', onPart = () => {}, wait = (ms) => new Promise((resolve) => setTimeout(resolve, ms)) } = {}) {
	let header = ''
	let rows = ''
	for (let i = 0; i < ids.length; i += MAX_TABLE_IDS) {
		const part = ids.slice(i, i + MAX_TABLE_IDS)
		const response = await patiently(() => fetchImpl(`${url}?ids=${part.join(',')}`, {
			credentials: 'same-origin',
			headers: { requesttoken: token, Accept: 'application/json' },
		}), wait)
		if (!response.ok) {
			throw new Error(`table answered ${response.status}`)
		}
		const answer = await response.json()
		if (typeof answer?.header !== 'string' || typeof answer?.rows !== 'string') {
			throw new Error('table answer has no lines')
		}
		header ||= answer.header
		rows += answer.rows
		onPart(answer, i + part.length)
	}
	return rows === '' ? '' : header + rows
}

/**
 * The name of the table: that of the one file, or the word for several with
 * the day.
 *
 * @param {object[]} nodes the Files nodes in the table
 * @param {string} several what several are called, "Invoices"
 * @param {Date} [now] for tests
 * @return {string} a file name
 */
export function tableName(nodes, several, now = new Date()) {
	if (nodes.length === 1) {
		return `${String(nodes[0].basename).replace(/(\.xml)?\.(xml|pdf|p7m|xsig)$/i, '')}.csv`
	}
	const day = [now.getFullYear(), now.getMonth() + 1, now.getDate()].map((part) => String(part).padStart(2, '0')).join('-')
	return `${several} ${day}.csv`
}

/**
 * Hands a text to the browser as a download.
 *
 * @param {string} name the file name
 * @param {string} text the content
 * @param {Document} [doc] for tests
 */
export function saveTable(name, text, doc = globalThis.document) {
	const url = URL.createObjectURL(new Blob([text], { type: 'text/csv;charset=utf-8' }))
	const link = doc.createElement('a')
	link.href = url
	link.download = name
	doc.body.append(link)
	link.click()
	link.remove()
	// Not at once: some browsers read the content only after the click.
	setTimeout(() => URL.revokeObjectURL(url), 1000)
}
