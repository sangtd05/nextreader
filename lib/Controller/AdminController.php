<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Felix Kurth
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\EbookReader\Controller;

use OCA\EbookReader\AppInfo\Application;
use OCA\EbookReader\Service\SelfUpdateService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IAppConfig;
use OCP\IRequest;

/** Admin-only (no #[NoAdminRequired]): self-update status, update and settings. */
class AdminController extends Controller {
	public function __construct(
		IRequest $request,
		private SelfUpdateService $selfUpdate,
		private IAppConfig $appConfig,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * @return JSONResponse<Http::STATUS_OK, array{self: array{installed: string, latest: ?string, available: bool, error: ?string}, settings: array{autoUpdate: bool, githubToken: bool}}, array{}>
	 */
	#[FrontpageRoute(verb: 'GET', url: '/admin/self-update/status')]
	public function status(bool $check = false): JSONResponse {
		return new JSONResponse(['self' => $this->selfUpdate->state($check), 'settings' => $this->readSettings()]);
	}

	/**
	 * @return JSONResponse<Http::STATUS_OK, array{from: string, to: string, updated: bool}, array{}>|JSONResponse<Http::STATUS_BAD_REQUEST, array{error: string}, array{}>
	 */
	#[FrontpageRoute(verb: 'POST', url: '/admin/self-update')]
	public function selfUpdate(): JSONResponse {
		@set_time_limit(0);
		ignore_user_abort(true);
		try {
			return new JSONResponse($this->selfUpdate->update());
		} catch (\Throwable $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}

	/**
	 * @return JSONResponse<Http::STATUS_OK, array{autoUpdate: bool, githubToken: bool}, array{}>
	 */
	#[FrontpageRoute(verb: 'POST', url: '/admin/settings')]
	public function settings(?bool $autoUpdate = null, ?string $githubToken = null): JSONResponse {
		if ($autoUpdate !== null) {
			$this->appConfig->setValueBool(Application::APP_ID, 'auto_update', $autoUpdate);
		}
		if ($githubToken !== null) {
			$this->appConfig->setValueString(Application::APP_ID, 'github_token', trim($githubToken), sensitive: true);
		}
		return new JSONResponse($this->readSettings());
	}

	/** @return array{autoUpdate: bool, githubToken: bool} */
	private function readSettings(): array {
		return [
			'autoUpdate' => $this->appConfig->getValueBool(Application::APP_ID, 'auto_update', false),
			'githubToken' => $this->appConfig->getValueString(Application::APP_ID, 'github_token', '') !== '',
		];
	}
}
