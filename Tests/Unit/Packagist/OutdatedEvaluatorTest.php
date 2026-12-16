<?php

declare(strict_types=1);

namespace WapplerSystems\ZabbixClient\Tests\Unit\Packagist;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;
use WapplerSystems\ZabbixClient\Packagist\InstalledPackage;
use WapplerSystems\ZabbixClient\Packagist\OutdatedEvaluator;
use WapplerSystems\ZabbixClient\Packagist\ReleaseList;

final class OutdatedEvaluatorTest extends UnitTestCase
{
    private const NOW = 1797379200; // 2026-12-16

    /**
     * @return list<array{version: string, time: int}>
     */
    private static function containerReleases(string $lastThreeReleaseDate): array
    {
        return [
            ['version' => '4.1.3', 'time' => strtotime('2026-11-20')],
            ['version' => '4.0.0', 'time' => strtotime('2025-10-01')],
            ['version' => '3.2.4', 'time' => strtotime($lastThreeReleaseDate)],
            ['version' => '3.2.1', 'time' => strtotime('2025-03-01')],
            ['version' => '3.1.0', 'time' => strtotime('2024-06-01')],
        ];
    }

    public static function evaluationProvider(): \Generator
    {
        yield 'patch update in the installed major, newer major only informational' => [
            'installed' => '3.2.1',
            'lastThreeReleaseDate' => '2026-06-01',
            'expected' => ['latestInMajor' => '3.2.4', 'level' => 'patch', 'newerMajor' => '4.1.3', 'staleMajor' => false],
        ];
        yield 'minor update in the installed major' => [
            'installed' => '3.1.0',
            'lastThreeReleaseDate' => '2026-06-01',
            'expected' => ['latestInMajor' => '3.2.4', 'level' => 'minor', 'newerMajor' => '4.1.3', 'staleMajor' => false],
        ];
        yield 'current in the installed major, a newer major is no update' => [
            'installed' => '3.2.4',
            'lastThreeReleaseDate' => '2026-06-01',
            'expected' => ['latestInMajor' => '3.2.4', 'level' => null, 'newerMajor' => '4.1.3', 'staleMajor' => false],
        ];
        yield 'installed major without a release for longer than the threshold' => [
            'installed' => '3.2.4',
            'lastThreeReleaseDate' => '2025-06-01',
            'expected' => ['latestInMajor' => '3.2.4', 'level' => null, 'newerMajor' => '4.1.3', 'staleMajor' => true],
        ];
        yield 'newest major is never stale' => [
            'installed' => '4.1.3',
            'lastThreeReleaseDate' => '2020-01-01',
            'expected' => ['latestInMajor' => '4.1.3', 'level' => null, 'newerMajor' => null, 'staleMajor' => false],
        ];
        yield 'installed version newer than any release, e.g. a patched fork' => [
            'installed' => '3.9.9',
            'lastThreeReleaseDate' => '2026-06-01',
            'expected' => ['latestInMajor' => '3.2.4', 'level' => null, 'newerMajor' => '4.1.3', 'staleMajor' => false],
        ];
    }

    /**
     * @param array{latestInMajor: string, level: ?string, newerMajor: ?string, staleMajor: bool} $expected
     */
    #[Test]
    #[DataProvider('evaluationProvider')]
    public function evaluateJudgesAgainstTheInstalledMajor(string $installed, string $lastThreeReleaseDate, array $expected): void
    {
        $releases = new ReleaseList(self::containerReleases($lastThreeReleaseDate), false, null);

        $status = (new OutdatedEvaluator())->evaluate(
            new InstalledPackage('b13/container', $installed, 'typo3-cms-extension'),
            $releases,
            self::NOW,
            365
        );

        self::assertSame($expected, [
            'latestInMajor' => $status['latestInMajor'],
            'level' => $status['level'],
            'newerMajor' => $status['newerMajor'],
            'staleMajor' => $status['staleMajor'],
        ]);
    }

    #[Test]
    public function evaluateReportsTheDateOfTheLastReleaseInTheInstalledMajor(): void
    {
        $releases = new ReleaseList(self::containerReleases('2026-06-01'), false, null);

        $status = (new OutdatedEvaluator())->evaluate(
            new InstalledPackage('b13/container', '3.2.1', 'typo3-cms-extension'),
            $releases,
            self::NOW,
            365
        );

        self::assertSame(strtotime('2026-06-01'), $status['lastReleaseInMajor']);
    }

    #[Test]
    public function evaluateTreatsEachZeroMinorAsItsOwnLine(): void
    {
        $releases = new ReleaseList([
            ['version' => '0.6.0', 'time' => strtotime('2026-10-01')],
            ['version' => '0.5.3', 'time' => strtotime('2026-09-01')],
            ['version' => '0.5.1', 'time' => strtotime('2026-01-01')],
        ], false, null);

        $status = (new OutdatedEvaluator())->evaluate(
            new InstalledPackage('vendor/young', '0.5.1', 'library'),
            $releases,
            self::NOW,
            365
        );

        self::assertSame('0.5.3', $status['latestInMajor']);
        self::assertSame('patch', $status['level']);
        self::assertSame('0.6.0', $status['newerMajor']);
    }

    #[Test]
    public function evaluateCarriesTheAbandonedFlag(): void
    {
        $releases = new ReleaseList([['version' => '1.0.0', 'time' => strtotime('2024-01-01')]], true, 'vendor/new');

        $status = (new OutdatedEvaluator())->evaluate(
            new InstalledPackage('vendor/old', '1.0.0', 'library'),
            $releases,
            self::NOW,
            365
        );

        self::assertTrue($status['abandoned']);
        self::assertSame('vendor/new', $status['replacement']);
    }
}
