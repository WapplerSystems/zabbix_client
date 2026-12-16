<?php

declare(strict_types=1);

namespace WapplerSystems\ZabbixClient\Tests\Unit\Packagist;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;
use WapplerSystems\ZabbixClient\Packagist\VersionLine;

final class VersionLineTest extends UnitTestCase
{
    public static function versionProvider(): \Generator
    {
        yield 'major release' => [
            'version' => '3.2.1',
            'expected' => '3',
        ];
        yield 'leading v' => [
            'version' => 'v14.0.3',
            'expected' => '14',
        ];
        yield 'four digit version' => [
            'version' => '1.2.3.4',
            'expected' => '1',
        ];
        yield 'zero major counts each minor as its own line' => [
            'version' => '0.5.2',
            'expected' => '0.5',
        ];
        yield 'zero major without patch' => [
            'version' => '0.12',
            'expected' => '0.12',
        ];
    }

    #[Test]
    #[DataProvider('versionProvider')]
    public function ofReturnsTheReleaseLine(string $version, string $expected): void
    {
        self::assertSame($expected, VersionLine::of($version));
    }

    #[Test]
    public function ofReturnsNullForAVersionWithoutNumbers(): void
    {
        self::assertNull(VersionLine::of('dev-main'));
    }
}
