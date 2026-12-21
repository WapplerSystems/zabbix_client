<?php
declare(strict_types=1);

namespace WapplerSystems\ZabbixClient\Tests\Unit\Service;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;
use WapplerSystems\ZabbixClient\Service\RecordFieldFilter;

class RecordFieldFilterTest extends UnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $GLOBALS['TCA']['tx_test_account'] = [
            'columns' => [
                'title' => ['config' => ['type' => 'input']],
                'login_credential' => ['config' => ['type' => 'password']],
                'legacy_credential' => ['config' => ['type' => 'input', 'eval' => 'trim,password']],
            ],
        ];
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['TCA']['tx_test_account']);
        parent::tearDown();
    }

    public static function protectedFieldDataProvider(): array
    {
        return [
            'be_users password' => ['be_users', 'password'],
            'be_users uc' => ['be_users', 'uc'],
            'be_users mfa' => ['be_users', 'mfa'],
            'be_users password_reset_token' => ['be_users', 'password_reset_token'],
            'be_users user_settings' => ['be_users', 'user_settings'],
            'fe_users password' => ['fe_users', 'password'],
            'fe_users uc' => ['fe_users', 'uc'],
            'fe_users mfa' => ['fe_users', 'mfa'],
            'fe_users felogin_forgotHash' => ['fe_users', 'felogin_forgotHash'],
            'TCA type password' => ['tx_test_account', 'login_credential'],
            'TCA eval password' => ['tx_test_account', 'legacy_credential'],
            'name contains secret' => ['sys_webhook', 'secret'],
            'name contains token' => ['tx_test_account', 'access_token'],
            'name contains hash, any case' => ['tx_test_account', 'Reset_HASH'],
            'name contains api key' => ['tx_test_account', 'service_apikey'],
        ];
    }

    #[Test]
    #[DataProvider('protectedFieldDataProvider')]
    public function isProtectedFieldDetectsCredentialColumns(string $table, string $field): void
    {
        self::assertTrue((new RecordFieldFilter())->isProtectedField($table, $field));
    }

    #[Test]
    public function isProtectedFieldKeepsRegularColumns(): void
    {
        $filter = new RecordFieldFilter();
        self::assertFalse($filter->isProtectedField('be_users', 'username'));
        self::assertFalse($filter->isProtectedField('tx_test_account', 'title'));
        self::assertFalse($filter->isProtectedField('pages', 'uid'));
    }

    #[Test]
    public function removeProtectedFieldsStripsOnlyProtectedColumns(): void
    {
        $record = (new RecordFieldFilter())->removeProtectedFields('fe_users', [
            'uid' => 1,
            'username' => 'jane',
            'password' => '$argon2id$...',
            'felogin_forgotHash' => 'abc',
            'mfa' => '{}',
            'uc' => 'a:0:{}',
        ]);
        self::assertSame(['uid' => 1, 'username' => 'jane'], $record);
    }
}
