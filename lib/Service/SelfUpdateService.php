<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Felix Kurth
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\EbookReader\Service;

use OCA\EbookReader\AppInfo\Application;
use OCP\App\IAppManager;
use OCP\Http\Client\IClientService;
use OCP\IAppConfig;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\ITempManager;
use Psr\Log\LoggerInterface;

/**
 * Updates the app itself from the releases of the fork repository: reads the latest release,
 * verifies the tarball against the release's SHA256SUMS.txt and swaps the app folder.
 */
class SelfUpdateService {
	private const REPO = 'sangtd05/nextreader';
	private const CACHE_KEY = 'self-release';
	private const ASSET = 'ebookreader.tar.gz';
	private ICache $cache;

	public function __construct(
		private IClientService $clientService,
		private IAppConfig $appConfig,
		private IAppManager $appManager,
		private ITempManager $tempManager,
		ICacheFactory $cacheFactory,
		private LoggerInterface $logger,
	) {
		$this->cache = $cacheFactory->createDistributed(Application::APP_ID . '-self');
	}

	public function installedVersion(): string {
		$installed = $this->appConfig->getValueString(Application::APP_ID, 'installed_version', '');
		return $installed !== '' ? $installed : $this->appManager->getAppVersion(Application::APP_ID);
	}

	/** @return array{version: string, name: string, notes: string, published: ?string, tarballUrl: string, sumsUrl: ?string} */
	public function release(bool $fresh = false): array {
		if (!$fresh && ($cached = $this->cache->get(self::CACHE_KEY)) !== null) {
			return $cached;
		}
		$url = 'https://api.github.com/repos/' . self::REPO . '/releases/latest';
		try {
			$response = $this->clientService->newClient()->get($url, ['timeout' => 30, 'headers' => $this->headers(true)]);
		} catch (\Throwable $e) {
			if (str_contains($e->getMessage(), '404')) {
				throw new \RuntimeException('No E-Book Reader release has been published yet');
			}
			if (str_contains($e->getMessage(), '403') || str_contains($e->getMessage(), '429')) {
				throw new \RuntimeException('GitHub rate limit reached; set a GitHub token in the E-Book Reader admin settings');
			}
			throw new \RuntimeException('Could not reach GitHub: ' . $e->getMessage());
		}
		$data = json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);
		$version = ltrim((string)($data['tag_name'] ?? ''), 'v');
		$tarball = null;
		$sums = null;
		foreach ($data['assets'] ?? [] as $asset) {
			$name = (string)($asset['name'] ?? '');
			if ($name === self::ASSET) {
				$tarball = $asset;
			} elseif ($name === 'SHA256SUMS.txt') {
				$sums = $asset;
			}
		}
		if ($version === '' || $tarball === null) {
			throw new \RuntimeException('The latest release has no ' . self::ASSET . ' asset');
		}
		$result = [
			'version' => $version,
			'name' => (string)($data['name'] ?? 'E-Book Reader ' . $version),
			'notes' => (string)($data['body'] ?? ''),
			'published' => $data['published_at'] ?? null,
			'tarballUrl' => (string)$tarball['browser_download_url'],
			'sumsUrl' => $sums['browser_download_url'] ?? null,
		];
		$this->cache->set(self::CACHE_KEY, $result, 3600);
		return $result;
	}

	/** @return array{installed: string, latest: ?string, available: bool, error: ?string} */
	public function state(bool $check = false): array {
		$installed = $this->installedVersion();
		try {
			$release = $this->release($check);
			$latest = $release['version'];
			$error = null;
		} catch (\Throwable $e) {
			$latest = null;
			$error = $e->getMessage();
		}
		return [
			'installed' => $installed,
			'latest' => $latest,
			'available' => $latest !== null && version_compare($latest, $installed, '>'),
			'error' => $error,
		];
	}

	/** @return array{from: string, to: string, updated: bool} */
	public function update(): array {
		$release = $this->release(true);
		$installed = $this->installedVersion();
		if (!version_compare($release['version'], $installed, '>')) {
			return ['from' => $installed, 'to' => $installed, 'updated' => false];
		}
		if ($release['sumsUrl'] === null) {
			throw new \RuntimeException('The release has no SHA256SUMS.txt, refusing to install an unverified build');
		}
		$target = dirname(__DIR__, 2);
		$parent = dirname($target);
		if (!is_writable($parent) || !is_writable($target)) {
			throw new \RuntimeException('The app folder is not writable by the web server; update it with the release tarball or deploy/install.sh instead');
		}
		$tmp = $this->tempManager->getTemporaryFile('.tar.gz');
		$staging = $parent . '/.ebookreader-new-' . bin2hex(random_bytes(4));
		$backup = $parent . '/.ebookreader-old-' . bin2hex(random_bytes(4));
		try {
			$this->download($release['tarballUrl'], $tmp);
			$sums = $this->fetchText($release['sumsUrl']);
			$expected = null;
			foreach (preg_split('/\R/', $sums) as $line) {
				if (preg_match('/^([0-9a-f]{64})\s+\*?(.+)$/i', trim($line), $m) && trim($m[2]) === self::ASSET) {
					$expected = strtolower($m[1]);
				}
			}
			if ($expected === null) {
				throw new \RuntimeException(self::ASSET . ' is not listed in SHA256SUMS.txt');
			}
			if (!hash_equals($expected, (string)hash_file('sha256', $tmp))) {
				throw new \RuntimeException(self::ASSET . ' checksum mismatch');
			}
			if (!@mkdir($staging, 0700) && !is_dir($staging)) {
				throw new \RuntimeException('Could not create a staging folder next to the app');
			}
			(new \PharData($tmp))->extractTo($staging, null, true);
			$root = $staging . '/' . Application::APP_ID;
			if (!is_file($root . '/appinfo/info.xml')) {
				throw new \RuntimeException('The build has no appinfo/info.xml');
			}
			if (!@rename($target, $backup)) {
				throw new \RuntimeException('Could not move the current app folder aside');
			}
			if (!@rename($root, $target)) {
				@rename($backup, $target);
				throw new \RuntimeException('Could not put the new build in place');
			}
			$this->delete($backup);
			$this->appManager->upgradeApp(Application::APP_ID);
			$this->cache->remove(self::CACHE_KEY);
			$this->logger->info("E-Book Reader updated {$installed} -> {$release['version']}");
			return ['from' => $installed, 'to' => $release['version'], 'updated' => true];
		} finally {
			@unlink($tmp);
			$this->delete($staging);
		}
	}

	private function download(string $url, string $target): void {
		$this->clientService->newClient()->get($url, [
			'sink' => $target,
			'timeout' => 600,
			'headers' => $this->headers(false),
		]);
	}

	private function fetchText(string $url): string {
		return (string)$this->clientService->newClient()->get($url, ['timeout' => 60, 'headers' => $this->headers(false)])->getBody();
	}

	/** @return array<string, string> */
	private function headers(bool $api): array {
		$headers = ['User-Agent' => 'EbookReader (Nextcloud app)'];
		if ($api) {
			$headers['Accept'] = 'application/vnd.github+json';
			$token = $this->appConfig->getValueString(Application::APP_ID, 'github_token', '');
			if ($token !== '') {
				$headers['Authorization'] = 'Bearer ' . $token;
			}
		}
		return $headers;
	}

	private function delete(string $path): void {
		if (is_dir($path) && !is_link($path)) {
			foreach (scandir($path) ?: [] as $entry) {
				if ($entry !== '.' && $entry !== '..') {
					$this->delete($path . '/' . $entry);
				}
			}
			@rmdir($path);
		} elseif (file_exists($path) || is_link($path)) {
			@unlink($path);
		}
	}
}
