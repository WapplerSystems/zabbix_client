<?php
declare(strict_types=1);

namespace WapplerSystems\ZabbixClient\Tests\Functional\Operation;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use WapplerSystems\ZabbixClient\Operation\GetRecords;

class GetRecordsTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'wapplersystems/zabbix_client',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/be_users.csv');
    }

    #[Test]
    public function executeReturnsSingleRecordByField(): void
    {
        $operation = new GetRecords();
        $result = $operation->execute([
            'table' => 'be_users',
            'field' => 'username',
            'value' => 'admin',
            'checkEnableFields' => false,
        ]);

        self::assertTrue($result->isSuccessful());
        $records = $result->getValue();
        self::assertIsArray($records);
        self::assertCount(1, $records);
        self::assertSame('admin', $records[0]['username']);
    }

    #[Test]
    public function executeReturnsMultipleRecords(): void
    {
        $operation = new GetRecords();
        $result = $operation->execute([
            'table' => 'be_users',
            'field' => 'deleted',
            'value' => '0',
            'checkEnableFields' => false,
        ]);

        self::assertTrue($result->isSuccessful());
        $records = $result->getValue();
        self::assertIsArray($records);
        self::assertGreaterThanOrEqual(2, count($records));
    }

    #[Test]
    public function executeWithArrayFieldsAndValues(): void
    {
        $operation = new GetRecords();
        $result = $operation->execute([
            'table' => 'be_users',
            'field' => ['username', 'admin'],
            'value' => ['username' => 'admin', 'admin' => '1'],
            'checkEnableFields' => false,
        ]);

        self::assertTrue($result->isSuccessful());
        $records = $result->getValue();
        self::assertIsArray($records);
        self::assertGreaterThanOrEqual(1, count($records));
    }

    #[Test]
    public function executeStripsProtectedFields(): void
    {
        $operation = new GetRecords();
        $result = $operation->execute([
            'table' => 'be_users',
            'field' => 'uid',
            'value' => '1',
            'checkEnableFields' => false,
        ]);

        $records = $result->getValue();
        self::assertArrayNotHasKey('password', $records[0]);
        self::assertArrayNotHasKey('uc', $records[0]);
    }

    #[Test]
    public function executeReturnsErrorForInvalidTable(): void
    {
        $operation = new GetRecords();
        $result = $operation->execute([
            'table' => 'nonexistent_table',
            'field' => 'uid',
            'value' => '1',
            'checkEnableFields' => false,
        ]);

        self::assertFalse($result->isSuccessful());
    }

    #[Test]
    public function executeReturnsEmptyArrayForNoMatches(): void
    {
        $operation = new GetRecords();
        $result = $operation->execute([
            'table' => 'be_users',
            'field' => 'username',
            'value' => 'nonexistent_user_' . uniqid(),
            'checkEnableFields' => false,
        ]);

        self::assertTrue($result->isSuccessful());
        $records = $result->getValue();
        self::assertIsArray($records);
        self::assertEmpty($records);
    }

    #[Test]
    public function executeWithValueListReturnsMatchingRecords(): void
    {
        $operation = new GetRecords();
        $result = $operation->execute([
            'table' => 'be_users',
            'field' => ['uid'],
            'value' => ['uid' => ['1', '2']],
            'checkEnableFields' => false,
        ]);

        self::assertTrue($result->isSuccessful());
        $uids = array_map(static fn(array $record): int => (int)$record['uid'], $result->getValue());
        sort($uids);
        self::assertSame([1, 2], $uids);
    }

    #[Test]
    public function executeBindsValueListInsteadOfInliningSql(): void
    {
        $operation = new GetRecords();
        $result = $operation->execute([
            'table' => 'be_users',
            'field' => ['uid'],
            'value' => ['uid' => ['0) OR (1=1']],
            'checkEnableFields' => false,
        ]);

        // inlined, this matched every row; bound as a string it matches none
        self::assertTrue($result->isSuccessful());
        self::assertSame([], $result->getValue());
    }

    #[Test]
    public function executeRejectsFilteringOnProtectedFields(): void
    {
        $operation = new GetRecords();
        $result = $operation->execute([
            'table' => 'be_users',
            'field' => ['password'],
            'value' => ['password' => ['x']],
            'checkEnableFields' => false,
        ]);

        self::assertFalse($result->isSuccessful());
    }

    #[Test]
    public function executeRejectsNestedOrEmptyValueLists(): void
    {
        $operation = new GetRecords();
        foreach ([['uid' => [['1']]], ['uid' => []]] as $value) {
            $result = $operation->execute([
                'table' => 'be_users',
                'field' => ['uid'],
                'value' => $value,
                'checkEnableFields' => false,
            ]);
            self::assertFalse($result->isSuccessful());
        }
    }

    #[Test]
    public function executeRejectsMixedScalarAndArrayParameters(): void
    {
        $operation = new GetRecords();
        $result = $operation->execute([
            'table' => 'be_users',
            'field' => 'uid',
            'value' => ['1'],
            'checkEnableFields' => false,
        ]);

        self::assertFalse($result->isSuccessful());
    }

    #[Test]
    public function executeStripsCredentialColumnsFromAllRecords(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/user_credentials.csv');
        $records = (new GetRecords())->execute([
            'table' => 'fe_users',
            'field' => 'username',
            'value' => 'web_user',
        ])->getValue();

        self::assertCount(1, $records);
        foreach (['password', 'mfa', 'uc'] as $column) {
            self::assertArrayNotHasKey($column, $records[0]);
        }

        $records = (new GetRecords())->execute([
            'table' => 'be_users',
            'field' => ['uid'],
            'value' => ['uid' => ['1', '10']],
        ])->getValue();
        self::assertCount(2, $records);
        foreach ($records as $record) {
            foreach (['password', 'mfa', 'password_reset_token', 'uc', 'user_settings'] as $column) {
                self::assertArrayNotHasKey($column, $record);
            }
        }
    }

    #[Test]
    public function executeRejectsCredentialColumnsInValueFilter(): void
    {
        self::assertFalse((new GetRecords())->execute([
            'table' => 'be_users',
            'field' => ['uid'],
            'value' => ['password_reset_token' => 'x'],
        ])->isSuccessful());
    }
}
