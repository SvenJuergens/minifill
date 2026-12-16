<?php

declare(strict_types=1);

namespace SvenJuergens\Minifill\Resource\Driver;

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

use SvenJuergens\Minifill\Service\RemoteFileFetcher;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Resource\Driver\LocalDriver;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Local driver that fetches a missing file before it is accessed for the first time.
 */
final class MinifillDriver extends LocalDriver
{
    /**
     * @var array<string, true> Files that are not requested again by this instance
     */
    private array $unavailableIdentifiers = [];

    public function fileExists(string $fileIdentifier): bool
    {
        $this->fetchMissingFile($fileIdentifier);
        return parent::fileExists($fileIdentifier);
    }

    public function getPublicUrl(string $identifier): ?string
    {
        $this->fetchMissingFile($identifier);
        return parent::getPublicUrl($identifier);
    }

    public function getFileContents(string $fileIdentifier): string
    {
        $this->fetchMissingFile($fileIdentifier);
        return parent::getFileContents($fileIdentifier);
    }

    public function getFileForLocalProcessing(string $fileIdentifier, bool $writable = true): string
    {
        $this->fetchMissingFile($fileIdentifier);
        return parent::getFileForLocalProcessing($fileIdentifier, $writable);
    }

    public function getFileInfoByIdentifier(string $fileIdentifier, array $propertiesToExtract = []): array
    {
        $this->fetchMissingFile($fileIdentifier);
        return parent::getFileInfoByIdentifier($fileIdentifier, $propertiesToExtract);
    }

    public function getPermissions(string $identifier): array
    {
        $this->fetchMissingFile($identifier);
        return parent::getPermissions($identifier);
    }

    public function hash(string $fileIdentifier, string $hashAlgorithm): string
    {
        $this->fetchMissingFile($fileIdentifier);
        return parent::hash($fileIdentifier, $hashAlgorithm);
    }

    public function dumpFileContents(string $identifier): void
    {
        $this->fetchMissingFile($identifier);
        parent::dumpFileContents($identifier);
    }

    public function deleteFile(string $fileIdentifier): bool
    {
        // The index entry outlives the file for a moment, the file must not come back in between.
        $this->unavailableIdentifiers[$fileIdentifier] = true;
        return parent::deleteFile($fileIdentifier);
    }

    /**
     * The identifiers in the database come from the remote system. They keep their upper case letters
     * even if the local file system ignores case, otherwise the files are not found in the index.
     */
    public function isCaseSensitiveFileSystem(): bool
    {
        return true;
    }

    private function fetchMissingFile(string $identifier): void
    {
        // Storage 0 is the fallback for the public directory, not a storage with indexed files.
        if (!$this->storageUid || isset($this->unavailableIdentifiers[$identifier])) {
            return;
        }

        $absolutePath = $this->getAbsolutePath($identifier);
        if (file_exists($absolutePath)) {
            return;
        }

        $publicUrl = parent::getPublicUrl($identifier);
        if ($publicUrl !== null && $this->isIndexed($identifier)) {
            GeneralUtility::makeInstance(RemoteFileFetcher::class)->fetch($publicUrl, $absolutePath);
        }
        if (!file_exists($absolutePath)) {
            $this->unavailableIdentifiers[$identifier] = true;
        }
    }

    /**
     * Limits requests to files TYPO3 knows. Names of new uploads, folders and processed files,
     * which TYPO3 creates again from the original, are not looked up on the remote system.
     */
    private function isIndexed(string $identifier): bool
    {
        return GeneralUtility::makeInstance(ConnectionPool::class)
            ->getConnectionForTable('sys_file')
            ->count(
                'uid',
                'sys_file',
                ['storage' => $this->storageUid, 'identifier_hash' => $this->hashIdentifier($identifier)]
            ) > 0;
    }
}
