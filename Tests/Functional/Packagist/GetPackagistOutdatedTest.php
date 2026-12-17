<?php

declare(strict_types=1);

namespace WapplerSystems\ZabbixClient\Tests\Functional\Packagist;

use Composer\InstalledVersions;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use WapplerSystems\ZabbixClient\OperationManager;

final class GetPackagistOutdatedTest extends FunctionalTestCase
{
    use WireMockTrait;

    protected array $testExtensionsToLoad = [
        'wapplersystems/zabbix_client',
    ];

    protected function setUp(): void
    {
        $this->configurationToUseInTestInstance = [
            'EXTENSIONS' => [
                'zabbix_client' => [
                    'packagist' => [
                        'repositoryUrl' => self::packagistMockUrl(),
                    ],
                ],
            ],
        ];
        parent::setUp();
        // Skip only after parent::setUp(): tearDown() of the testing framework needs the instance.
        $this->skipWithoutMock();
        $this->get(CacheManager::class)->getCache('zabbixclient_packagist')->flush();
        $this->resetMock();
    }

    /**
     * psr/log is a regular dependency of the core in every installation.
     *
     * @return array{installed: string, patch: string, nextMajor: string}
     */
    private static function psrLogVersions(): array
    {
        $installed = ltrim((string)InstalledVersions::getPrettyVersion('psr/log'), 'v');
        [$major, $minor, $patch] = array_map('intval', explode('.', $installed . '.0.0'));

        return [
            'installed' => $installed,
            'patch' => sprintf('%d.%d.%d', $major, $minor, $patch + 1),
            'nextMajor' => sprintf('%d.0.0', $major + 1),
        ];
    }

    #[Test]
    public function executeReportsAPatchInTheInstalledMajorAndTheNewerMajorSeparately(): void
    {
        $versions = self::psrLogVersions();
        $this->stubAllMetadataMissing();
        $this->stubMetadata('psr/log', self::metadataBody('psr/log', [
            ['version' => $versions['nextMajor'], 'time' => '2026-11-01T00:00:00+00:00'],
            ['version' => $versions['patch'], 'time' => '2026-10-01T00:00:00+00:00'],
            ['version' => $versions['installed'], 'time' => '2026-01-01T00:00:00+00:00'],
        ]));

        $result = $this->get(OperationManager::class)->executeOperation('GetPackagistOutdated', ['scope' => 'other']);

        self::assertTrue($result->isSuccessful());
        $packages = array_column($result->getValue()['packages'], null, 'package');
        self::assertSame($versions['patch'], $packages['psr/log']['latestInMajor']);
        self::assertSame('patch', $packages['psr/log']['level']);
        self::assertSame($versions['nextMajor'], $packages['psr/log']['newerMajor']);
        self::assertFalse($packages['psr/log']['staleMajor']);
    }

    #[Test]
    public function executeReportsAMajorWithoutRecentReleasesAsStale(): void
    {
        $versions = self::psrLogVersions();
        $this->stubAllMetadataMissing();
        $this->stubMetadata('psr/log', self::metadataBody('psr/log', [
            ['version' => $versions['nextMajor'], 'time' => '2026-11-01T00:00:00+00:00'],
            ['version' => $versions['installed'], 'time' => '2020-01-01T00:00:00+00:00'],
        ]));

        $result = $this->get(OperationManager::class)->executeOperation('GetPackagistOutdated', ['scope' => 'other', 'staleDays' => '365']);

        self::assertGreaterThanOrEqual(1, $result->getValue()['staleMajorCount']);
        $packages = array_column($result->getValue()['packages'], null, 'package');
        self::assertTrue($packages['psr/log']['staleMajor']);
    }

    #[Test]
    public function executeLeavesTheCoreOutByDefault(): void
    {
        $this->stubAllMetadataMissing();

        $this->get(OperationManager::class)->executeOperation('GetPackagistOutdated', ['scope' => 'other']);

        self::assertSame(0, $this->countMetadataRequests('typo3/cms-core'));
    }

    #[Test]
    public function executeChecksTheCoreOnRequest(): void
    {
        $this->stubAllMetadataMissing();

        $this->get(OperationManager::class)->executeOperation('GetPackagistOutdated', ['scope' => 'other', 'includeCore' => '1']);

        self::assertSame(1, $this->countMetadataRequests('typo3/cms-core'));
    }

    #[Test]
    public function executeListsPackagesUnknownToPackagist(): void
    {
        $this->stubAllMetadataMissing();

        $result = $this->get(OperationManager::class)->executeOperation('GetPackagistOutdated', ['scope' => 'other']);

        self::assertTrue($result->isSuccessful());
        self::assertContains('psr/log', $result->getValue()['notOnPackagist']);
    }

    #[Test]
    public function executeFailsWhenPackagistCannotBeReached(): void
    {
        $this->callMockAdmin('POST', '/__admin/mappings', [
            'request' => [
                'method' => 'GET',
                'urlPathPattern' => '/packagist/p2/.*',
            ],
            'response' => [
                'status' => 503,
            ],
        ]);

        $result = $this->get(OperationManager::class)->executeOperation('GetPackagistOutdated', ['scope' => 'other']);

        self::assertFalse($result->isSuccessful());
    }

    #[Test]
    public function executeCountsPackagesThatCouldNotBeFetched(): void
    {
        $this->stubAllMetadataMissing();
        $this->stubMetadata('psr/log', ['status' => 503]);

        $result = $this->get(OperationManager::class)->executeOperation('GetPackagistOutdated', ['scope' => 'other']);

        self::assertTrue($result->isSuccessful());
        self::assertSame(1, $result->getValue()['failedCount']);
        self::assertArrayHasKey('psr/log', $result->getValue()['failed']);
    }

    #[Test]
    public function executeRejectsAnUnknownScope(): void
    {
        $result = $this->get(OperationManager::class)->executeOperation('GetPackagistOutdated', ['scope' => 'everything']);

        self::assertFalse($result->isSuccessful());
    }
}
