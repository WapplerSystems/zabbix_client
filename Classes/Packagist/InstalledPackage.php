<?php

declare(strict_types=1);

namespace WapplerSystems\ZabbixClient\Packagist;

final class InstalledPackage
{
    public function __construct(
        public readonly string $name,
        public readonly string $version,
        public readonly string $type,
    ) {
    }

    public function isTypo3Extension(): bool
    {
        return $this->type === 'typo3-cms-extension';
    }

    public function isTypo3Core(): bool
    {
        return $this->type === 'typo3-cms-framework';
    }
}
