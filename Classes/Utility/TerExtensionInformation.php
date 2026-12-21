<?php

declare(strict_types=1);

namespace WapplerSystems\ZabbixClient\Utility;

/**
 * This file is part of the "zabbix_client" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Package\PackageInterface;
use TYPO3\CMS\Core\Package\PackageManager;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\VersionNumberUtility;

/**
 * Reads TER information (review state, newer versions) for the extensions of this
 * installation directly from the extension manager's TER table.
 *
 * ListUtility::getAvailableAndInstalledExtensionsWithAdditionalInformation() is not
 * used on purpose: since TYPO3 v14 it resolves the dependencies of every update
 * candidate, which takes 20+ seconds once the TER list is loaded — far beyond the
 * monitoring timeout. The checks here only need the installed versions.
 */
final class TerExtensionInformation
{
    public const REVIEW_STATE_INSECURE = -1;
    public const REVIEW_STATE_OUTDATED = -2;

    private const TER_TABLE = 'tx_extensionmanager_domain_model_extension';

    public function isAvailable(): bool
    {
        return ExtensionManagementUtility::isLoaded('extensionmanager');
    }

    /**
     * Extensions whose installed version carries the given TER review state.
     *
     * @return array{loaded: list<array{extensionKey: string, version: string}>, existing: list<array{extensionKey: string, version: string}>}
     */
    public function findExtensionsByReviewState(int $reviewState): array
    {
        $result = ['loaded' => [], 'existing' => []];
        if (!$this->isAvailable()) {
            return $result;
        }

        $packageManager = GeneralUtility::makeInstance(PackageManager::class);
        $installedVersions = [];
        foreach ($packageManager->getAvailablePackages() as $package) {
            $version = $this->getPackageVersion($package);
            if ($version !== '') {
                $installedVersions[$package->getPackageKey()] = $version;
            }
        }
        if ($installedVersions === []) {
            return $result;
        }

        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable(self::TER_TABLE);
        $queryBuilder->getRestrictions()->removeAll();
        $rows = $queryBuilder
            ->select('extension_key', 'version')
            ->from(self::TER_TABLE)
            ->where(
                $queryBuilder->expr()->eq(
                    'review_state',
                    $queryBuilder->createNamedParameter($reviewState, Connection::PARAM_INT)
                ),
                $queryBuilder->expr()->in(
                    'extension_key',
                    $queryBuilder->createNamedParameter(array_keys($installedVersions), Connection::PARAM_STR_ARRAY)
                )
            )
            ->executeQuery()
            ->fetchAllAssociative();

        foreach ($rows as $row) {
            $extensionKey = (string)$row['extension_key'];
            if (($installedVersions[$extensionKey] ?? null) !== (string)$row['version']) {
                continue;
            }
            $scope = $packageManager->isPackageActive($extensionKey) ? 'loaded' : 'existing';
            $result[$scope][] = ['extensionKey' => $extensionKey, 'version' => (string)$row['version']];
        }

        return $result;
    }

    /**
     * Whether TER knows a newer, not insecure version within the same major version
     * as the installed one. Returns null if TER does not know the extension at all.
     */
    public function hasNewerVersionInSameMajor(string $extensionKey): ?bool
    {
        if (!$this->isAvailable()) {
            return null;
        }
        $packageManager = GeneralUtility::makeInstance(PackageManager::class);
        if (!$packageManager->isPackageAvailable($extensionKey)) {
            return null;
        }
        $installedVersion = $this->getPackageVersion($packageManager->getPackage($extensionKey));
        if ($installedVersion === '') {
            return null;
        }
        $installed = VersionNumberUtility::convertVersionNumberToInteger($installedVersion);
        $nextMajor = (intdiv($installed, 1000000) + 1) * 1000000;

        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable(self::TER_TABLE);
        $queryBuilder->getRestrictions()->removeAll();
        $row = $queryBuilder
            ->selectLiteral(
                'COUNT(*) AS known',
                // $installed and $nextMajor are integers computed from the installed version, the rest is constant
                // nosemgrep: typo3-raw-sql-from-input
                'SUM(CASE WHEN ' . $queryBuilder->quoteIdentifier('integer_version') . ' > ' . $installed
                . ' AND ' . $queryBuilder->quoteIdentifier('integer_version') . ' < ' . $nextMajor
                . ' AND ' . $queryBuilder->quoteIdentifier('review_state') . ' <> ' . self::REVIEW_STATE_INSECURE
                . ' THEN 1 ELSE 0 END) AS newer'
            )
            ->from(self::TER_TABLE)
            ->where(
                $queryBuilder->expr()->eq('extension_key', $queryBuilder->createNamedParameter($extensionKey))
            )
            ->executeQuery()
            ->fetchAssociative();

        if ((int)($row['known'] ?? 0) === 0) {
            return null;
        }
        return (int)($row['newer'] ?? 0) > 0;
    }

    private function getPackageVersion(PackageInterface $package): string
    {
        try {
            return (string)$package->getPackageMetaData()->getVersion();
        } catch (\Error) {
            // MetaData::$version stays uninitialized for packages without a version (e.g. local path packages)
            return '';
        }
    }
}
