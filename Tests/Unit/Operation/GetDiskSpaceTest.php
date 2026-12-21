<?php
declare(strict_types=1);

namespace WapplerSystems\ZabbixClient\Tests\Unit\Operation;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;
use WapplerSystems\ZabbixClient\Operation\GetDiskSpace;

class GetDiskSpaceTest extends UnitTestCase
{
    #[Test]
    public function executeReturnsSuccessfulResult(): void
    {
        $operation = new GetDiskSpace();
        $result = $operation->execute();

        self::assertTrue($result->isSuccessful());
    }

    #[Test]
    public function executeReturnsTotalAndFreeSpace(): void
    {
        $operation = new GetDiskSpace();
        $result = $operation->execute();
        $value = $result->getValue();

        self::assertIsArray($value);
        self::assertArrayHasKey('total', $value);
        self::assertArrayHasKey('free', $value);
    }

    #[Test]
    public function executeReturnsPositiveValues(): void
    {
        $operation = new GetDiskSpace();
        $result = $operation->execute();
        $value = $result->getValue();

        self::assertGreaterThan(0, $value['total']);
        self::assertGreaterThanOrEqual(0, $value['free']);
    }

    #[Test]
    public function freeSpaceIsLessThanOrEqualToTotal(): void
    {
        $operation = new GetDiskSpace();
        $result = $operation->execute();
        $value = $result->getValue();

        self::assertLessThanOrEqual($value['total'], $value['free']);
    }

    #[Test]
    public function executeWithPathInsideProject(): void
    {
        $operation = new GetDiskSpace();
        $result = $operation->execute(['path' => Environment::getProjectPath() . '/']);
        $value = $result->getValue();

        self::assertTrue($result->isSuccessful());
        self::assertGreaterThan(0, $value['total']);
    }

    public static function pathOutsideProjectDataProvider(): array
    {
        return [
            'root' => ['/'],
            'tmp' => ['/tmp'],
            'traversal' => ['{project}/../'],
            'missing' => ['{project}/does-not-exist-' . 'zbx'],
            'array' => [['/']],
        ];
    }

    #[Test]
    #[DataProvider('pathOutsideProjectDataProvider')]
    public function executeRejectsPathOutsideProject(mixed $path): void
    {
        if (is_string($path)) {
            $path = str_replace('{project}', Environment::getProjectPath(), $path);
        }
        $result = (new GetDiskSpace())->execute(['path' => $path]);

        self::assertFalse($result->isSuccessful());
    }
}
