<?php

declare(strict_types=1);

namespace SvenJuergens\Minifill\Service;

/*
 * This file is part of the TYPO3 extension minifill.
 *
 * Based on the extension filefill, (c) Nicole Hummel
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\GuzzleException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Resource\Security\FileNameValidator;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Downloads a file from the configured domain.
 */
final class RemoteFileFetcher
{
    private const CONNECT_TIMEOUT = 5;

    private bool $isUnreachable = false;

    public function __construct(
        private readonly ExtensionConfiguration $extensionConfiguration,
        private readonly FileNameValidator $fileNameValidator,
        private readonly LoggerInterface $logger,
        private readonly RequestFactory $requestFactory,
    ) {}

    /**
     * @param string $publicUrl URL of the file on this system, the path is the same on the remote system
     * @param string $targetPath Absolute path the file is stored at
     */
    public function fetch(string $publicUrl, string $targetPath): void
    {
        $path = ltrim((string)parse_url($publicUrl, PHP_URL_PATH), '/');
        $baseUrl = $this->getBaseUrl();

        if ($this->isUnreachable
            || $path === ''
            || $baseUrl === ''
            || $this->isOwnHost($baseUrl)
            || !$this->fileNameValidator->isValid(basename($targetPath))
        ) {
            return;
        }

        $temporaryPath = GeneralUtility::tempnam('minifill_');
        try {
            $response = $this->requestFactory->request($baseUrl . $path, 'GET', [
                'sink' => $temporaryPath,
                'http_errors' => false,
                'connect_timeout' => self::CONNECT_TIMEOUT,
            ]);
            $response->getBody()->close();

            if (!$this->isExpectedFile($response, $targetPath)) {
                $this->logger->notice('Remote system has no file "{path}" (status {status})', [
                    'path' => $path,
                    'status' => $response->getStatusCode(),
                ]);
                return;
            }

            GeneralUtility::mkdir_deep(dirname($targetPath));
            rename($temporaryPath, $targetPath);
            GeneralUtility::fixPermissions($targetPath);
        } catch (ConnectException $exception) {
            // One timeout per request is enough, a page can miss many files.
            $this->isUnreachable = true;
            $this->logger->warning('Remote system is not reachable: {reason}', [
                'reason' => $exception->getMessage(),
            ]);
        } catch (GuzzleException $exception) {
            $this->logger->warning('Fetching file "{path}" failed: {reason}', [
                'path' => $path,
                'reason' => $exception->getMessage(),
            ]);
        } finally {
            if (is_file($temporaryPath)) {
                unlink($temporaryPath);
            }
        }
    }

    private function getBaseUrl(): string
    {
        $domain = trim((string)$this->extensionConfiguration->get('minifill', 'domain'));
        if ($domain === '') {
            return '';
        }
        if (!str_contains($domain, '://')) {
            $domain = 'https://' . $domain;
        }
        return rtrim($domain, '/') . '/';
    }

    /**
     * Prevents the remote system from asking itself when its own configuration has the extension enabled.
     */
    private function isOwnHost(string $baseUrl): bool
    {
        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;

        return $request instanceof ServerRequestInterface
            && strcasecmp($request->getUri()->getHost(), (string)parse_url($baseUrl, PHP_URL_HOST)) === 0;
    }

    /**
     * Login, maintenance and error pages can be delivered with status 200.
     */
    private function isExpectedFile(ResponseInterface $response, string $targetPath): bool
    {
        if ($response->getStatusCode() !== 200) {
            return false;
        }
        $isHtml = str_starts_with(strtolower($response->getHeaderLine('Content-Type')), 'text/html');
        $expectsHtml = in_array(strtolower(pathinfo($targetPath, PATHINFO_EXTENSION)), ['html', 'htm'], true);

        return !$isHtml || $expectsHtml;
    }
}
