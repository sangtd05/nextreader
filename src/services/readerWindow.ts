/**
 * SPDX-FileCopyrightText: 2026 Felix Kurth
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import { generateUrl } from '@nextcloud/router'

/**
 * @param fileId
 */
export function readerUrl(fileId: number | string): string {
	return generateUrl('/apps/ebookreader/read/{fileId}', { fileId: String(fileId) }) + '?standalone=1'
}

/**
 * @param fileId
 */
export function openReaderWindow(fileId: number | string): void {
	const win = window.open(readerUrl(fileId), '_blank')
	if (win) {
		win.opener = null
	}
}
