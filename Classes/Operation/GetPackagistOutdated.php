<?php

declare(strict_types=1);

namespace WapplerSystems\ZabbixClient\Operation;

use Composer\InstalledVersions;
use WapplerSystems\ZabbixClient\Attribute\MonitoringOperation;
use WapplerSystems\ZabbixClient\OperationResult;
use WapplerSystems\ZabbixClient\Packagist\InstalledPackageFilter;
use WapplerSystems\ZabbixClient\Packagist\OutdatedEvaluator;
use WapplerSystems\ZabbixClient\Service\PackagistClient;

/**
 * Reports outdated packages from the Packagist metadata, without a composer binary on the
 * server. Updates count within the installed major only; newer majors, abandoned packages and
 * majors without a release for "staleDays" are reported separately.
 */
#[MonitoringOperation('GetPackagistOutdated')]
final class GetPackagistOutdated implements IOperation
{
    public function __construct(
        private readonly InstalledPackageFilter $packageFilter,
        private readonly PackagistClient $packagistClient,
        private readonly OutdatedEvaluator $evaluator,
    ) {
    }

    public function execute(array $parameter = []): OperationResult
    {
        if (!class_exists(InstalledVersions::class)) {
            return new OperationResult(false, 'Composer runtime API not available');
        }
        $scope = (string)($parameter['scope'] ?? InstalledPackageFilter::SCOPE_ALL);
        if (!in_array($scope, [InstalledPackageFilter::SCOPE_ALL, InstalledPackageFilter::SCOPE_EXTENSIONS, InstalledPackageFilter::SCOPE_OTHER], true)) {
            return new OperationResult(false, 'Unknown scope "' . $scope . '", use all, extensions or other');
        }
        $staleDays = max(1, (int)($parameter['staleDays'] ?? 365));

        $installed = $this->packageFilter->fromRawData(InstalledVersions::getAllRawData(), (bool)($parameter['includeDev'] ?? false));
        $packages = $this->packageFilter->filter($installed['packages'], $scope, (bool)($parameter['includeCore'] ?? false));
        $fetched = $this->packagistClient->fetchReleases(array_map(static fn($package): string => $package->name, $packages));

        if ($packages !== [] && $fetched['failed'] !== [] && count($fetched['failed']) === count($packages)) {
            return new OperationResult(false, 'Packagist could not be reached: ' . reset($fetched['failed']));
        }

        $now = time();
        $counts = ['outdated' => 0, 'patch' => 0, 'minor' => 0, 'newerMajor' => 0, 'abandoned' => 0, 'staleMajor' => 0];
        $reported = [];
        foreach ($packages as $package) {
            if (!isset($fetched['releases'][$package->name])) {
                continue;
            }
            $status = $this->evaluator->evaluate(
                $package,
                $fetched['releases'][$package->name],
                $now,
                $staleDays
            );
            if ($status['level'] !== null) {
                $counts['outdated']++;
                $counts[$status['level']]++;
            }
            $counts['newerMajor'] += $status['newerMajor'] !== null ? 1 : 0;
            $counts['abandoned'] += $status['abandoned'] ? 1 : 0;
            $counts['staleMajor'] += $status['staleMajor'] ? 1 : 0;
            if ($status['level'] !== null || $status['newerMajor'] !== null || $status['abandoned']) {
                $reported[] = $status;
            }
        }

        return new OperationResult(true, [
            'scope' => $scope,
            'staleDays' => $staleDays,
            'checked' => count($fetched['releases']),
            'outdatedCount' => $counts['outdated'],
            'patchCount' => $counts['patch'],
            'minorCount' => $counts['minor'],
            'newerMajorCount' => $counts['newerMajor'],
            'abandonedCount' => $counts['abandoned'],
            'staleMajorCount' => $counts['staleMajor'],
            'packages' => $reported,
            'notOnPackagist' => $fetched['missing'],
            'failedCount' => count($fetched['failed']),
            'failed' => $fetched['failed'],
            'unresolved' => $installed['unresolved'],
        ]);
    }
}
