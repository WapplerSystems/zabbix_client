<?php

declare(strict_types=1);

namespace WapplerSystems\ZabbixClient\Tests\Unit\Packagist;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;
use WapplerSystems\ZabbixClient\Packagist\ReleaseList;

final class ReleaseListTest extends UnitTestCase
{
    #[Test]
    public function fromMetadataExpandsMinifiedEntriesAndKeepsStableReleasesOnly(): void
    {
        $metadata = [
            'minified' => 'composer/2.0',
            'packages' => [
                'b13/container' => [
                    ['name' => 'b13/container', 'version' => '4.0.0-beta1', 'time' => '2026-01-10T10:00:00+00:00', 'type' => 'typo3-cms-extension'],
                    ['version' => 'v3.2.4', 'time' => '2026-06-01T10:00:00+00:00'],
                    ['version' => '3.2.1', 'time' => '2025-11-01T10:00:00+00:00'],
                    ['version' => 'dev-main', 'time' => '2026-12-01T10:00:00+00:00'],
                ],
            ],
        ];

        $list = ReleaseList::fromMetadata($metadata, 'b13/container');

        self::assertSame(['3.2.4', '3.2.1'], array_column($list->releases, 'version'));
        self::assertSame(strtotime('2026-06-01T10:00:00+00:00'), $list->releases[0]['time']);
        self::assertFalse($list->abandoned);
    }

    #[Test]
    public function fromMetadataSortsReleasesNewestFirst(): void
    {
        $metadata = [
            'packages' => [
                'vendor/package' => [
                    ['name' => 'vendor/package', 'version' => '1.10.0', 'time' => '2026-01-01T00:00:00+00:00'],
                    ['version' => '2.0.0', 'time' => '2026-02-01T00:00:00+00:00'],
                    ['version' => '1.9.0', 'time' => '2025-12-01T00:00:00+00:00'],
                ],
            ],
        ];

        $list = ReleaseList::fromMetadata($metadata, 'vendor/package');

        self::assertSame(['2.0.0', '1.10.0', '1.9.0'], array_column($list->releases, 'version'));
    }

    #[Test]
    public function fromMetadataReportsAnAbandonedPackageWithItsReplacement(): void
    {
        $metadata = [
            'packages' => [
                'vendor/old' => [
                    ['name' => 'vendor/old', 'version' => '1.0.0', 'time' => '2024-01-01T00:00:00+00:00', 'abandoned' => 'vendor/new'],
                ],
            ],
        ];

        $list = ReleaseList::fromMetadata($metadata, 'vendor/old');

        self::assertTrue($list->abandoned);
        self::assertSame('vendor/new', $list->replacement);
    }

    #[Test]
    public function fromMetadataHonoursUnsetFieldsOfMinifiedEntries(): void
    {
        $metadata = [
            'minified' => 'composer/2.0',
            'packages' => [
                'vendor/revived' => [
                    ['name' => 'vendor/revived', 'version' => '2.0.0', 'time' => '2026-01-01T00:00:00+00:00'],
                    ['version' => '1.0.0', 'time' => '2024-01-01T00:00:00+00:00', 'abandoned' => true],
                    ['version' => '0.9.0', 'time' => '2023-01-01T00:00:00+00:00', 'abandoned' => '__unset'],
                ],
            ],
        ];

        $list = ReleaseList::fromMetadata($metadata, 'vendor/revived');

        self::assertFalse($list->abandoned);
        self::assertCount(3, $list->releases);
    }

    #[Test]
    public function fromMetadataReturnsAnEmptyListForAnotherPackage(): void
    {
        $list = ReleaseList::fromMetadata(['packages' => []], 'vendor/missing');

        self::assertSame([], $list->releases);
    }
}
