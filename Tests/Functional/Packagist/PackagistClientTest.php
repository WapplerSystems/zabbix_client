<?php

declare(strict_types=1);

namespace WapplerSystems\ZabbixClient\Tests\Functional\Packagist;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Cache\Backend\FileBackend;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use WapplerSystems\ZabbixClient\Service\PackagistClient;

final class PackagistClientTest extends FunctionalTestCase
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

    #[Test]
    public function fetchReleasesReturnsTheReleasesOfAPackage(): void
    {
        $this->stubMetadata('vendor/one', self::metadataBody('vendor/one', [
            ['version' => '1.0.1', 'time' => '2026-01-01T00:00:00+00:00'],
        ]));
        $subject = $this->get(PackagistClient::class);

        $result = $subject->fetchReleases(['vendor/one']);

        self::assertSame('1.0.1', $result['releases']['vendor/one']->releases[0]['version']);
        self::assertSame([], $result['missing']);
        self::assertSame([], $result['failed']);
    }

    #[Test]
    public function fetchReleasesReportsAPackageUnknownToPackagistAsMissing(): void
    {
        $this->stubAllMetadataMissing();
        $subject = $this->get(PackagistClient::class);

        $result = $subject->fetchReleases(['acme/private-package']);

        self::assertSame(['acme/private-package'], $result['missing']);
        self::assertSame([], $result['releases']);
    }

    #[Test]
    public function fetchReleasesReportsAServerErrorAsFailed(): void
    {
        $this->stubMetadata('vendor/broken', ['status' => 500]);
        $subject = $this->get(PackagistClient::class);

        $result = $subject->fetchReleases(['vendor/broken']);

        self::assertArrayHasKey('vendor/broken', $result['failed']);
        self::assertSame([], $result['releases']);
    }

    #[Test]
    public function fetchReleasesReportsAConnectionResetAsFailed(): void
    {
        $this->stubMetadata('vendor/reset', ['fault' => 'CONNECTION_RESET_BY_PEER']);
        $subject = $this->get(PackagistClient::class);

        $result = $subject->fetchReleases(['vendor/reset']);

        self::assertArrayHasKey('vendor/reset', $result['failed']);
    }

    #[Test]
    public function fetchReleasesAnswersASecondCallFromTheCache(): void
    {
        $this->stubMetadata('vendor/cached', self::metadataBody('vendor/cached', [
            ['version' => '2.0.0', 'time' => '2026-01-01T00:00:00+00:00'],
        ]));
        $subject = $this->get(PackagistClient::class);

        $subject->fetchReleases(['vendor/cached']);
        $result = $subject->fetchReleases(['vendor/cached']);

        self::assertArrayHasKey('vendor/cached', $result['releases']);
        self::assertSame(1, $this->countMetadataRequests('vendor/cached'));
    }

    #[Test]
    public function fetchReleasesFetchesAgainOnceTheCachedEntryExpired(): void
    {
        $this->stubMetadata('vendor/expiring', self::metadataBody('vendor/expiring', [
            ['version' => '3.0.0', 'time' => '2026-01-01T00:00:00+00:00'],
        ]));
        $subject = $this->get(PackagistClient::class);
        $subject->fetchReleases(['vendor/expiring']);
        $now = $GLOBALS['EXEC_TIME'];

        $GLOBALS['EXEC_TIME'] = $now + 86401;
        $subject->fetchReleases(['vendor/expiring']);
        $GLOBALS['EXEC_TIME'] = $now;

        self::assertSame(2, $this->countMetadataRequests('vendor/expiring'));
    }

    #[Test]
    public function fetchReleasesDoesNotCacheAFailure(): void
    {
        $this->stubMetadata('vendor/flaky', ['status' => 503]);
        $subject = $this->get(PackagistClient::class);

        $subject->fetchReleases(['vendor/flaky']);
        $subject->fetchReleases(['vendor/flaky']);

        self::assertSame(2, $this->countMetadataRequests('vendor/flaky'));
    }

    #[Test]
    public function fetchReleasesCachesOnlyTheReleaseData(): void
    {
        $this->stubMetadata('vendor/large', self::metadataBody('vendor/large', [
            ['version' => '1.2.0', 'time' => '2026-01-01T00:00:00+00:00', 'description' => 'not-needed-for-the-check'],
        ]));
        $subject = $this->get(PackagistClient::class);

        $subject->fetchReleases(['vendor/large']);

        $backend = $this->get(CacheManager::class)->getCache('zabbixclient_packagist')->getBackend();
        self::assertInstanceOf(FileBackend::class, $backend);
        $cached = implode('', array_map('file_get_contents', array_filter(glob($backend->getCacheDirectory() . '*') ?: [], 'is_file')));
        self::assertStringContainsString('1.2.0', $cached);
        self::assertStringNotContainsString('not-needed-for-the-check', $cached);
    }

    #[Test]
    public function fetchReleasesRequestsSeveralPackagesInParallel(): void
    {
        $names = [];
        for ($index = 1; $index <= 8; $index++) {
            $names[] = 'vendor/slow-' . $index;
            $this->stubMetadata('vendor/slow-' . $index, self::metadataBody('vendor/slow-' . $index, [
                ['version' => '1.0.0', 'time' => '2026-01-01T00:00:00+00:00'],
            ]) + ['fixedDelayMilliseconds' => 1000]);
        }
        $subject = $this->get(PackagistClient::class);

        $start = hrtime(true);
        $result = $subject->fetchReleases($names);
        $seconds = (hrtime(true) - $start) / 1e9;

        self::assertCount(8, $result['releases']);
        self::assertLessThan(4.0, $seconds);
    }

    #[Test]
    public function fetchReleasesStopsRequestingWhenPackagistAnswersNothing(): void
    {
        $names = [];
        for ($index = 1; $index <= 40; $index++) {
            $names[] = 'vendor/unreachable-' . $index;
            $this->stubMetadata('vendor/unreachable-' . $index, ['fault' => 'CONNECTION_RESET_BY_PEER']);
        }
        $subject = $this->get(PackagistClient::class);

        $result = $subject->fetchReleases($names);

        $requests = 0;
        foreach ($names as $name) {
            $requests += $this->countMetadataRequests($name);
        }
        self::assertCount(40, $result['failed']);
        self::assertSame([], $result['releases']);
        self::assertLessThan(16, $requests);
    }
}
