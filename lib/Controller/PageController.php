<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Felix Kurth
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\EbookReader\Controller;

use OCA\EbookReader\AppInfo\Application;
use OCA\EbookReader\Service\SettingsService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\DataDisplayResponse;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\IRequest;
use OCP\IUserSession;
use OCP\L10N\IFactory;
use OCP\Util;

class PageController extends Controller {
	/** Languages written right to left (primary language subtag). Nextcloud sets dir for them itself; the app repeats it for its own language. */
	private const RTL_LANGUAGES = ['ar', 'fa', 'he', 'ps', 'ug', 'ur'];

	/** Service worker that serves the sanitized section documents under a same-origin HTTP URL (for browser translation extensions). */
	private const SERVICE_WORKER_JS = <<<'JS'
const CACHE_NAME = 'ebookreader-sections-v1'
self.addEventListener('install', () => self.skipWaiting())
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()))
self.addEventListener('fetch', (event) => {
	const url = new URL(event.request.url)
	if (!url.pathname.includes('/__section/')) {
		return
	}
	event.respondWith((async () => {
		const cache = await caches.open(CACHE_NAME)
		const hit = await cache.match(event.request)
		if (hit) {
			return hit
		}
		return new Response('', { status: 404, headers: { 'Content-Type': 'text/plain' } })
	})())
})
JS;

	public function __construct(
		IRequest $request,
		private IInitialState $initialState,
		private SettingsService $settings,
		private IUserSession $userSession,
		private IFactory $l10nFactory,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[FrontpageRoute(verb: 'GET', url: '/')]
	public function index(): TemplateResponse {
		return $this->render();
	}

	#[PublicPage]
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[FrontpageRoute(verb: 'GET', url: '/sw')]
	public function serviceWorker(): DataDisplayResponse {
		return new DataDisplayResponse(self::SERVICE_WORKER_JS, Http::STATUS_OK, [
			'Content-Type' => 'application/javascript; charset=utf-8',
			'Service-Worker-Allowed' => '/',
			'Cache-Control' => 'no-cache, no-store, must-revalidate',
		]);
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[FrontpageRoute(verb: 'GET', url: '/read/{fileId}')]
	public function read(int $fileId): TemplateResponse {
		return $this->render(true);
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[FrontpageRoute(verb: 'GET', url: '/edit/{fileId}')]
	public function edit(int $fileId): TemplateResponse {
		return $this->render();
	}

	private function render(bool $standalone = false): TemplateResponse {
		$user = $this->userSession->getUser();
		if ($user !== null) {
			$this->initialState->provideInitialState('settings', $this->settings->get($user->getUID()));
		}
		// The language of the app's translations can differ from the one of the page (the app may use a different one, e.g. when core has no translation for it).
		$language = $this->l10nFactory->findLanguage(Application::APP_ID);
		$this->initialState->provideInitialState('l10n', [
			'language' => $language,
			'rtl' => in_array(strtolower(explode('_', $language)[0]), self::RTL_LANGUAGES, true),
		]);
		// l10n/<lang>.js (OC.L10N.register) for t()/n() in the frontend; addScript() would add it too.
		Util::addTranslations(Application::APP_ID);
		Util::addScript(Application::APP_ID, 'ebookreader-main');
		Util::addStyle(Application::APP_ID, 'ebookreader-main');
		$renderAs = $standalone ? TemplateResponse::RENDER_AS_BASE : TemplateResponse::RENDER_AS_USER;
		return new TemplateResponse(Application::APP_ID, 'main', [], $renderAs);
	}
}
