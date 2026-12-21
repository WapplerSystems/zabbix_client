<?php
declare(strict_types=1);

namespace WapplerSystems\ZabbixClient\Tests\Functional\Operation;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use WapplerSystems\ZabbixClient\OperationManager;
use WapplerSystems\ZabbixClient\OperationResult;

/**
 * Integration test that verifies all registered operations can be
 * instantiated via DI and executed without fatal errors.
 */
class AllOperationsIntegrationTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'wapplersystems/zabbix_client',
        'typo3/cms-scheduler',
        'typo3/cms-install',
    ];

    /**
     * Operations that require no parameters or can run with safe defaults.
     */
    public static function parameterlessOperationProvider(): array
    {
        return [
            'GetPHPVersion' => ['GetPHPVersion', []],
            'GetTYPO3Version' => ['GetTYPO3Version', []],
            'GetTYPO3Version as integer' => ['GetTYPO3Version', ['asInteger' => '1']],
            'GetDiskSpace' => ['GetDiskSpace', []],
            'GetApplicationContext' => ['GetApplicationContext', []],
            'GetDatabaseVersion' => ['GetDatabaseVersion', []],
            'HasFailedSchedulerTask' => ['HasFailedSchedulerTask', []],
            'HasStuckSchedulerTask' => ['HasStuckSchedulerTask', []],
            'GetLastSchedulerRun' => ['GetLastSchedulerRun', []],
            'GetOpCacheStatus' => ['GetOpCacheStatus', []],
            'HasMissingDefaultMailSettings' => ['HasMissingDefaultMailSettings', []],
            'HasDeprecationLogEnabled' => ['HasDeprecationLogEnabled', []],
            'HasRemainingUpdates' => ['HasRemainingUpdates', []],
            'GetComposerPackages' => ['GetComposerPackages', []],
            'GetComposerPackages filtered' => ['GetComposerPackages', ['types' => 'typo3-cms-extension']],
        ];
    }

    /**
     * Operations that shell out to composer or to the image processor, or need Packagist. Whether they can succeed
     * depends on the environment - the functional test instance is a throwaway directory without a
     * composer.json - so they are only required not to blow up.
     */
    public static function environmentDependentOperationProvider(): array
    {
        return [
            'GetComposerAudit' => ['GetComposerAudit', []],
            'GetComposerOutdated' => ['GetComposerOutdated', []],
            'GetComposerVersion' => ['GetComposerVersion', []],
            // needs Packagist; the extension scope keeps it to a few requests
            'GetPackagistOutdated' => ['GetPackagistOutdated', ['scope' => 'extensions']],
            // depends on ImageMagick/GraphicsMagick, Ghostscript and their PDF policy
            'HasPdfPreviewSupport' => ['HasPdfPreviewSupport', []],
        ];
    }

    /**
     * Operations that require specific parameters to avoid exceptions.
     */
    public static function parameterizedOperationProvider(): array
    {
        return [
            'GetRecord by uid' => [
                'GetRecord',
                ['table' => 'be_users', 'field' => 'uid', 'value' => '1', 'checkEnableFields' => false],
            ],
            'GetRecords by username' => [
                'GetRecords',
                ['table' => 'be_users', 'field' => 'username', 'value' => 'admin', 'checkEnableFields' => false],
            ],
            'HasForbiddenUsers' => [
                'HasForbiddenUsers',
                ['usernames' => 'admin'],
            ],
            'GetExtensionVersion' => [
                'GetExtensionVersion',
                ['extensionKey' => 'zabbix_client'],
            ],
            'CheckPathExists file' => [
                'CheckPathExists',
                ['path' => '/tmp'],
            ],
            'GetLogResults' => [
                'GetLogResults',
                ['filter' => 'FailedLogins'],
            ],
        ];
    }

    #[Test]
    #[DataProvider('parameterlessOperationProvider')]
    public function operationExecutesWithoutFatalError(string $operationName, array $params): void
    {
        $operationManager = $this->get(OperationManager::class);

        self::assertTrue($operationManager->hasOperation($operationName), 'Operation ' . $operationName . ' is not registered');

        $result = $operationManager->executeOperation($operationName, $params);

        self::assertInstanceOf(OperationResult::class, $result);
        self::assertTrue($result->isSuccessful(), 'Operation ' . $operationName . ' failed: ' . print_r($result->getValue(), true));
    }

    #[Test]
    #[DataProvider('environmentDependentOperationProvider')]
    public function environmentDependentOperationExecutesWithoutFatalError(string $operationName, array $params): void
    {
        $operationManager = $this->get(OperationManager::class);

        self::assertTrue($operationManager->hasOperation($operationName), 'Operation ' . $operationName . ' is not registered');

        $result = $operationManager->executeOperation($operationName, $params);

        self::assertInstanceOf(OperationResult::class, $result);
        if (!$result->isSuccessful()) {
            // A clean refusal is the expected outcome where composer cannot run.
            self::assertIsString($result->getValue());
        }
    }

    #[Test]
    #[DataProvider('parameterizedOperationProvider')]
    public function parameterizedOperationExecutesWithoutFatalError(string $operationName, array $params): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/be_users.csv');

        $operationManager = $this->get(OperationManager::class);

        self::assertTrue($operationManager->hasOperation($operationName), 'Operation ' . $operationName . ' is not registered');

        $result = $operationManager->executeOperation($operationName, $params);

        self::assertInstanceOf(OperationResult::class, $result);
    }

    /**
     * Without a site configuration no host is allowed, so every explicit URL or domain is refused.
     */
    public static function urlOutsideConfiguredSitesProvider(): array
    {
        return [
            'GetRobotsTxtStatus file' => ['GetRobotsTxtStatus', ['url' => 'file:///etc/passwd']],
            'GetRobotsTxtStatus path' => ['GetRobotsTxtStatus', ['url' => '/etc/passwd']],
            'GetSitemapStatus php wrapper' => ['GetSitemapStatus', ['url' => 'php://filter/resource=/etc/passwd']],
            'GetSitemapStatus foreign host' => ['GetSitemapStatus', ['url' => 'http://127.0.0.1:6379/']],
            'GetResponseTime file' => ['GetResponseTime', ['url' => 'file:///etc/passwd']],
            'GetResponseTime foreign host' => ['GetResponseTime', ['url' => 'http://169.254.169.254/']],
            'GetSSLCertificateExpiry host and port' => ['GetSSLCertificateExpiry', ['domain' => '127.0.0.1:22']],
            'GetSSLCertificateExpiry foreign host' => ['GetSSLCertificateExpiry', ['domain' => 'example.com']],
            'HasScriptExecutionInPublicDirs foreign host' => ['HasScriptExecutionInPublicDirs', ['url' => 'http://127.0.0.1/']],
            'GetDiskSpace outside project' => ['GetDiskSpace', ['path' => '/']],
        ];
    }

    #[Test]
    #[DataProvider('urlOutsideConfiguredSitesProvider')]
    public function operationRefusesTargetsOutsideTheInstallation(string $operationName, array $params): void
    {
        $result = $this->get(OperationManager::class)->executeOperation($operationName, $params);

        self::assertFalse($result->isSuccessful());
        self::assertIsString($result->getValue());
    }

    #[Test]
    public function allRegisteredOperationsAreDiscoverable(): void
    {
        $operationManager = $this->get(OperationManager::class);

        $expectedOperations = [
            'GetPHPVersion',
            'GetTYPO3Version',
            'GetDiskSpace',
            'GetApplicationContext',
            'GetDatabaseVersion',
            'HasFailedSchedulerTask',
            'HasStuckSchedulerTask',
            'GetLastSchedulerRun',
            'HasForbiddenUsers',
            'GetRecord',
            'GetRecords',
            'GetExtensionList',
            'GetExtensionVersion',
            'CheckPathExists',
            'GetFilesystemChecksum',
            'GetLogResults',
            'GetOpCacheStatus',
            'HasMissingDefaultMailSettings',
            'HasDeprecationLogEnabled',
            'HasRemainingUpdates',
            'GetTotalLogFilesSize',
            'GetComposerAudit',
            'GetComposerOutdated',
            'GetComposerVersion',
            'HasPdfPreviewSupport',
            'GetPackagistOutdated',
        ];

        foreach ($expectedOperations as $operationName) {
            self::assertTrue(
                $operationManager->hasOperation($operationName),
                'Expected operation ' . $operationName . ' is not registered in OperationManager'
            );
        }
    }
}
