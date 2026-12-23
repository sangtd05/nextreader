/**
 * SPDX-FileCopyrightText: 2026 Felix Kurth
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import axios from '@nextcloud/axios'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'

import '@nextcloud/dialogs/style.css'

interface SelfState {
	installed: string
	latest: string | null
	available: boolean
	error: string | null
}

interface Settings {
	autoUpdate: boolean
	githubToken: boolean
}

interface AdminState {
	self: SelfState
	settings: Settings
}

const root = document.getElementById('ebookreader-admin')
let state: AdminState = {
	self: { installed: '', latest: null, available: false, error: null },
	settings: { autoUpdate: false, githubToken: false },
}
let busy = false

const url = (path: string): string => generateUrl('/apps/ebookreader/admin' + path)

/**
 * @param tag
 * @param text
 * @param attrs
 */
function el<K extends keyof HTMLElementTagNameMap>(tag: K, text = '', attrs: Record<string, string | boolean> = {}): HTMLElementTagNameMap[K] {
	const node = document.createElement(tag)
	node.textContent = text
	for (const [key, value] of Object.entries(attrs)) {
		if (value === false) {
			continue
		}
		node.setAttribute(key, value === true ? '' : value)
	}
	return node
}

/**
 *
 * @param check
 */
async function refresh(check = false): Promise<void> {
	const { data } = await axios.get<AdminState>(url('/self-update/status'), { params: { check } })
	state = data
	render()
}

/**
 *
 */
async function updateSelf(): Promise<void> {
	busy = true
	render()
	try {
		const { data } = await axios.post<{ from: string, to: string, updated: boolean }>(url('/self-update'))
		showSuccess(data.updated
			? t('ebookreader', 'E-Book Reader updated to {version}', { version: data.to })
			: t('ebookreader', 'E-Book Reader is already up to date'))
		await refresh(true)
	} catch (error) {
		const failure = error as { response?: { data?: { error?: string } }, message?: string }
		showError(failure.response?.data?.error ?? failure.message ?? t('ebookreader', 'Update failed'))
	} finally {
		busy = false
		render()
	}
}

/**
 * @param patch
 * @param patch.autoUpdate
 * @param patch.githubToken
 */
async function saveSettings(patch: { autoUpdate?: boolean, githubToken?: string }): Promise<void> {
	try {
		const { data } = await axios.post<Settings>(url('/settings'), patch)
		state.settings = data
		showSuccess(t('ebookreader', 'Saved'))
		render()
	} catch (error) {
		const failure = error as { response?: { data?: { error?: string } }, message?: string }
		showError(failure.response?.data?.error ?? failure.message ?? t('ebookreader', 'Could not save the settings'))
	}
}

/**
 *
 */
function render(): void {
	if (!root) {
		return
	}
	const self = state.self
	const settings = state.settings
	const auto = el('input', '', { type: 'checkbox', id: 'ebookreader-auto', class: 'checkbox' })
	auto.checked = settings.autoUpdate
	auto.addEventListener('change', () => {
		void saveSettings({ autoUpdate: auto.checked })
	})
	const token = el('input', '', {
		type: 'password',
		placeholder: settings.githubToken ? t('ebookreader', 'A token is set') : 'github_pat_…',
		autocomplete: 'off',
	})
	const current = self.error
		? el('span', self.error)
		: el('span', self.available
				? t('ebookreader', 'Update available: {version}', { version: self.latest ?? '' })
				: (self.latest ? t('ebookreader', 'Up to date') : ''))

	root.replaceChildren(
		el('h2', t('ebookreader', 'E-Book Reader')),
		el('h3', t('ebookreader', 'E-Book Reader itself')),
		el('p', t('ebookreader', 'Installed version: {version}', { version: self.installed }) + ' ', {}),
	)
	const status = root.lastElementChild as HTMLElement | null
	if (status) {
		status.append(current, ' ')
		if (busy) {
			status.append(el('span', '', { class: 'icon-loading-small' }))
		} else if (self.available) {
			const button = el('button', t('ebookreader', 'Update E-Book Reader'), { class: 'primary' })
			button.addEventListener('click', () => void updateSelf())
			status.append(button)
		}
	}
	const check = el('button', t('ebookreader', 'Check for updates'))
	check.addEventListener('click', () => void refresh(true).catch((error: Error) => showError(error.message)))
	root.append(
		el('p', '', {}),
		check,
		el('h3', t('ebookreader', 'Updates')),
		el('p', '', {}),
	)
	const autoRow = root.children[root.children.length - 1] as HTMLElement
	autoRow.append(auto, el('label', t('ebookreader', 'Install new releases automatically (checked daily by the background job)'), { for: 'ebookreader-auto' }))

	const tokenHelp = el('p', t('ebookreader', 'Without a token GitHub allows 60 release lookups per hour from this server. A token with no scopes raises that to 5000.'), { class: 'settings-hint' })
	const tokenRow = el('p', '', {})
	const save = el('button', t('ebookreader', 'Save'))
	save.addEventListener('click', () => void saveSettings({ githubToken: token.value }))
	tokenRow.append(token, save)
	if (settings.githubToken) {
		const clear = el('button', t('ebookreader', 'Clear'))
		clear.addEventListener('click', () => void saveSettings({ githubToken: '' }))
		tokenRow.append(clear)
	}
	root.append(
		el('h3', t('ebookreader', 'GitHub token (optional)')),
		tokenHelp,
		tokenRow,
	)
}

if (root) {
	refresh(false).then(() => refresh(true)).catch((error: Error) => showError(error.message))
}
