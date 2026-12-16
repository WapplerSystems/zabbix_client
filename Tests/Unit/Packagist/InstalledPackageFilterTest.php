<?php

declare(strict_types=1);

namespace WapplerSystems\ZabbixClient\Tests\Unit\Packagist;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;
use WapplerSystems\ZabbixClient\Packagist\InstalledPackage;
use WapplerSystems\ZabbixClient\Packagist\InstalledPackageFilter;

final class InstalledPackageFilterTest extends UnitTestCase
{
    public static function scopeProvider(): \Generator
    {
        yield 'all packages without the core' => [
            'scope' => 'all',
            'includeCore' => false,
            'expected' => ['b13/container', 'guzzlehttp/guzzle'],
        ];
        yield 'all packages with the core' => [
            'scope' => 'all',
            'includeCore' => true,
            'expected' => ['b13/container', 'guzzlehttp/guzzle', 'typo3/cms-core'],
        ];
        yield 'TYPO3 extensions only' => [
            'scope' => 'extensions',
            'includeCore' => false,
            'expected' => ['b13/container'],
        ];
        yield 'other packages only' => [
            'scope' => 'other',
            'includeCore' => false,
            'expected' => ['guzzlehttp/guzzle'],
        ];
        yield 'other packages with the core' => [
            'scope' => 'other',
            'includeCore' => true,
            'expected' => ['guzzlehttp/guzzle', 'typo3/cms-core'],
        ];
    }

    /**
     * @param list<string> $expected
     */
    #[Test]
    #[DataProvider('scopeProvider')]
    public function filterKeepsThePackagesOfTheScope(string $scope, bool $includeCore, array $expected): void
    {
        $packages = [
            new InstalledPackage('b13/container', '3.2.1', 'typo3-cms-extension'),
            new InstalledPackage('guzzlehttp/guzzle', '7.9.0', 'library'),
            new InstalledPackage('typo3/cms-core', '14.3.1', 'typo3-cms-framework'),
        ];

        $filtered = (new InstalledPackageFilter())->filter($packages, $scope, $includeCore);

        self::assertSame($expected, array_map(static fn(InstalledPackage $package): string => $package->name, $filtered));
    }

    #[Test]
    public function fromRawDataSkipsRootVirtualDevAndBranchPackages(): void
    {
        $raw = [[
            'root' => ['name' => 'acme/site'],
            'versions' => [
                'acme/site' => ['pretty_version' => '1.0.0', 'type' => 'project'],
                'b13/container' => ['pretty_version' => 'v3.2.1', 'type' => 'typo3-cms-extension'],
                'psr/log-implementation' => ['provided' => ['1.0']],
                'phpunit/phpunit' => ['pretty_version' => '11.5.0', 'type' => 'library', 'dev_requirement' => true],
                'vendor/forked' => ['pretty_version' => 'dev-main', 'type' => 'library'],
            ],
        ]];

        $result = (new InstalledPackageFilter())->fromRawData($raw, false);

        self::assertEquals([new InstalledPackage('b13/container', '3.2.1', 'typo3-cms-extension')], $result['packages']);
        self::assertSame(['vendor/forked' => 'dev-main'], $result['unresolved']);
    }

    #[Test]
    public function fromRawDataIncludesDevRequirementsOnRequest(): void
    {
        $raw = [[
            'root' => ['name' => 'acme/site'],
            'versions' => [
                'phpunit/phpunit' => ['pretty_version' => '11.5.0', 'type' => 'library', 'dev_requirement' => true],
            ],
        ]];

        $result = (new InstalledPackageFilter())->fromRawData($raw, true);

        self::assertCount(1, $result['packages']);
    }
}
