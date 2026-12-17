<?php

declare(strict_types=1);

namespace WapplerSystems\ZabbixClient\Packagist;

use Composer\Semver\Semver;
use Composer\Semver\VersionParser;

/**
 * Stable releases of one package, newest first, built from the Packagist metadata
 * (https://repo.packagist.org/p2/<vendor>/<package>.json).
 */
final class ReleaseList
{
    /**
     * @param list<array{version: string, time: int}> $releases
     */
    public function __construct(
        public readonly array $releases,
        public readonly bool $abandoned,
        public readonly ?string $replacement,
    ) {
    }

    /**
     * @param array<array-key, mixed> $metadata
     */
    public static function fromMetadata(array $metadata, string $packageName): self
    {
        $entries = $metadata['packages'][$packageName] ?? [];
        if (!is_array($entries) || $entries === []) {
            return new self([], false, null);
        }

        $parser = new VersionParser();
        $byVersion = [];
        $current = [];
        $first = null;
        foreach ($entries as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            // Minified metadata only lists the fields that differ from the previous entry.
            foreach ($entry as $key => $value) {
                if ($value === '__unset') {
                    unset($current[$key]);
                    continue;
                }
                $current[$key] = $value;
            }
            $first ??= $current;

            $version = ltrim((string)($current['version'] ?? ''), 'v');
            $time = strtotime((string)($current['time'] ?? ''));
            if ($version === '' || $time === false || !self::isStable($parser, $version)) {
                continue;
            }
            $byVersion[$version] = $time;
        }

        $versions = Semver::rsort(array_map('strval', array_keys($byVersion)));
        $releases = [];
        foreach ($versions as $version) {
            $releases[] = ['version' => $version, 'time' => $byVersion[$version]];
        }

        $abandoned = $first['abandoned'] ?? false;

        return new self(
            $releases,
            $abandoned !== false && $abandoned !== null,
            is_string($abandoned) && $abandoned !== '' ? $abandoned : null,
        );
    }

    private static function isStable(VersionParser $parser, string $version): bool
    {
        try {
            $parser->normalize($version);
        } catch (\UnexpectedValueException) {
            return false;
        }

        return VersionParser::parseStability($version) === 'stable';
    }
}
