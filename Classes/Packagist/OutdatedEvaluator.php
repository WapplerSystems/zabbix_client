<?php

declare(strict_types=1);

namespace WapplerSystems\ZabbixClient\Packagist;

use Composer\Semver\Comparator;

/**
 * Judges an installed package against its releases within the installed major. A newer major
 * alone is no update: extensions often maintain several majors for the same TYPO3 version.
 */
final class OutdatedEvaluator
{
    /**
     * @return array{
     *     package: string,
     *     type: string,
     *     version: string,
     *     latestInMajor: ?string,
     *     level: ?string,
     *     newerMajor: ?string,
     *     lastReleaseInMajor: ?int,
     *     staleMajor: bool,
     *     abandoned: bool,
     *     replacement: ?string
     * }
     */
    public function evaluate(InstalledPackage $package, ReleaseList $releases, int $now, int $staleDays): array
    {
        $line = VersionLine::of($package->version);
        $latestInMajor = null;
        $lastReleaseInMajor = null;
        foreach ($releases->releases as $release) {
            if (VersionLine::of($release['version']) !== $line) {
                continue;
            }
            $latestInMajor ??= $release['version'];
            $lastReleaseInMajor = max($lastReleaseInMajor ?? 0, $release['time']);
        }

        $newest = $releases->releases[0]['version'] ?? null;
        $newerMajor = $newest !== null
            && VersionLine::of($newest) !== $line
            && Comparator::greaterThan($newest, $package->version) ? $newest : null;

        return [
            'package' => $package->name,
            'type' => $package->type,
            'version' => $package->version,
            'latestInMajor' => $latestInMajor,
            'level' => $this->updateLevel($package->version, $latestInMajor),
            'newerMajor' => $newerMajor,
            'lastReleaseInMajor' => $lastReleaseInMajor,
            'staleMajor' => $newerMajor !== null
                && $lastReleaseInMajor !== null
                && $now - $lastReleaseInMajor > $staleDays * 86400,
            'abandoned' => $releases->abandoned,
            'replacement' => $releases->replacement,
        ];
    }

    private function updateLevel(string $installed, ?string $latestInMajor): ?string
    {
        if ($latestInMajor === null || !Comparator::greaterThan($latestInMajor, $installed)) {
            return null;
        }
        preg_match('/^(\d+)\.(\d+)/', $installed, $current);
        preg_match('/^(\d+)\.(\d+)/', $latestInMajor, $target);
        if ($current[1] !== '0' && ($current[2] ?? '0') !== ($target[2] ?? '0')) {
            return 'minor';
        }

        return 'patch';
    }
}
