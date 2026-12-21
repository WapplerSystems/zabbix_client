<?php
declare(strict_types=1);

namespace WapplerSystems\ZabbixClient\Tests\Functional\Operation;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use WapplerSystems\ZabbixClient\Operation\GetRecord;

class GetRecordTest extends FunctionalTestCase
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
    public function executeReturnsRecordByUid(): void
    {
        $operation = new GetRecord();
        $result = $operation->execute([
            'table' => 'be_users',
            'field' => 'uid',
            'value' => '1',
            'checkEnableFields' => false,
        ]);

        self::assertTrue($result->isSuccessful());
        $record = $result->getValue();
        self::assertIsArray($record);
        self::assertEquals(1, $record['uid']);
    }

    #[Test]
    public function executeStripsProtectedFields(): void
    {
        $operation = new GetRecord();
        $result = $operation->execute([
            'table' => 'be_users',
            'field' => 'uid',
            'value' => '1',
            'checkEnableFields' => false,
        ]);

        $record = $result->getValue();
        self::assertArrayNotHasKey('password', $record);
        self::assertArrayNotHasKey('uc', $record);
    }

    #[Test]
    public function executeReturnsFalseForNonExistentRecord(): void
    {
        $operation = new GetRecord();
        $result = $operation->execute([
            'table' => 'be_users',
            'field' => 'uid',
            'value' => '99999',
            'checkEnableFields' => false,
        ]);

        self::assertTrue($result->isSuccessful());
        self::assertFalse($result->getValue());
    }

    #[Test]
    public function executeReturnsErrorForInvalidTable(): void
    {
        $operation = new GetRecord();
        $result = $operation->execute([
            'table' => 'nonexistent_table',
            'field' => 'uid',
            'value' => '1',
            'checkEnableFields' => false,
        ]);

        self::assertFalse($result->isSuccessful());
    }

    #[Test]
    public function executeReturnsErrorForInvalidField(): void
    {
        $operation = new GetRecord();
        $result = $operation->execute([
            'table' => 'be_users',
            'field' => 'nonexistent_field',
            'value' => '1',
            'checkEnableFields' => false,
        ]);

        self::assertFalse($result->isSuccessful());
    }

    #[Test]
    public function executeByUsernameField(): void
    {
        $operation = new GetRecord();
        $result = $operation->execute([
            'table' => 'be_users',
            'field' => 'username',
            'value' => 'admin',
            'checkEnableFields' => false,
        ]);

        self::assertTrue($result->isSuccessful());
        $record = $result->getValue();
        self::assertSame('admin', $record['username']);
    }

    #[Test]
    public function executeRejectsProtectedFieldAndNonScalarValue(): void
    {
        $operation = new GetRecord();
        self::assertFalse($operation->execute([
            'table' => 'be_users',
            'field' => 'password',
            'value' => 'x',
            'checkEnableFields' => false,
        ])->isSuccessful());
        self::assertFalse($operation->execute([
            'table' => 'be_users',
            'field' => 'uid',
            'value' => ['1'],
            'checkEnableFields' => false,
        ])->isSuccessful());
    }

    #[Test]
    public function executeStripsCredentialColumnsOfBackendUsers(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/user_credentials.csv');
        $record = (new GetRecord())->execute([
            'table' => 'be_users',
            'field' => 'uid',
            'value' => '10',
        ])->getValue();

        self::assertSame('mfa_user', $record['username']);
        foreach (['password', 'mfa', 'password_reset_token', 'uc', 'user_settings'] as $column) {
            self::assertArrayNotHasKey($column, $record);
        }
    }

    #[Test]
    public function executeStripsCredentialColumnsOfFrontendUsers(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/user_credentials.csv');
        $record = (new GetRecord())->execute([
            'table' => 'fe_users',
            'field' => 'uid',
            'value' => '20',
        ])->getValue();

        self::assertSame('web_user', $record['username']);
        foreach (['password', 'mfa', 'uc'] as $column) {
            self::assertArrayNotHasKey($column, $record);
        }
    }

    #[Test]
    public function executeRejectsCredentialColumnsAsFilter(): void
    {
        $operation = new GetRecord();
        foreach (['be_users' => ['mfa', 'password_reset_token', 'uc'], 'fe_users' => ['mfa', 'password']] as $table => $columns) {
            foreach ($columns as $column) {
                self::assertFalse($operation->execute([
                    'table' => $table,
                    'field' => $column,
                    'value' => 'x',
                ])->isSuccessful(), $table . '.' . $column);
            }
        }
    }
}
