<?php

declare(strict_types=1);

namespace WapplerSystems\ZabbixClient\Packagist;

/**
 * Reads the installed packages from the composer runtime data and narrows them to a scope:
 * "extensions" (TYPO3 extensions), "other" (everything else) or "all". The TYPO3 core is left out
 * unless requested, because HasUpdate and HasSecurityUpdate already report it.
 */
final class InstalledPackageFilter
{
    public const SCOPE_ALL = 'all';
    public const SCOPE_EXTENSIONS = 'extensions';
    public const SCOPE_OTHER = 'other';

    /**
     * @param array<array-key, mixed> $raw result of InstalledVersions::getAllRawData()
     * @return array{packages: list<InstalledPackage>, unresolved: array<string, string>}
     */
    public function fromRawData(array $raw, bool $includeDev): array
    {
        $packages = [];
        $unresolved = [];
        foreach ($raw as $installed) {
            if (!is_array($installed)) {
                continue;
            }
            $rootName = $installed['root']['name'] ?? null;
            foreach ($installed['versions'] ?? [] as $name => $package) {
                if ($name === $rootName || !isset($package['pretty_version'])) {
                    continue;
                }
                if (!$includeDev && ($package['dev_requirement'] ?? false)) {
                    continue;
                }
                $version = ltrim((string)$package['pretty_version'], 'v');
                if (VersionLine::of($version) === null || str_ends_with($version, '-dev')) {
                    $unresolved[(string)$name] = $version;
                    continue;
                }
                $packages[(string)$name] = new InstalledPackage((string)$name, $version, (string)($package['type'] ?? ''));
            }
        }
        ksort($packages);
        ksort($unresolved);

        return [
            'packages' => array_values($packages),
            'unresolved' => $unresolved,
        ];
    }

    /**
     * @param list<InstalledPackage> $packages
     * @return list<InstalledPackage>
     */
    public function filter(array $packages, string $scope, bool $includeCore): array
    {
        $filtered = [];
        foreach ($packages as $package) {
            if ($package->isTypo3Core() && !$includeCore) {
                continue;
            }
            if ($scope === self::SCOPE_EXTENSIONS && !$package->isTypo3Extension()) {
                continue;
            }
            if ($scope === self::SCOPE_OTHER && $package->isTypo3Extension()) {
                continue;
            }
            $filtered[] = $package;
        }

        return $filtered;
    }
}
