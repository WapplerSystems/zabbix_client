<?php

declare(strict_types=1);

namespace WapplerSystems\ZabbixClient\Packagist;

/**
 * The release line a version belongs to: its major, or major and minor below 1.0, where composer
 * treats every minor as a line of its own.
 */
final class VersionLine
{
    public static function of(string $version): ?string
    {
        if (preg_match('/^v?(\d+)(?:\.(\d+))?/', $version, $matches) !== 1) {
            return null;
        }
        if ($matches[1] === '0') {
            return '0.' . ($matches[2] ?? '0');
        }

        return $matches[1];
    }
}
