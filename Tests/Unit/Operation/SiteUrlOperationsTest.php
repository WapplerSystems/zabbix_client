<?php
declare(strict_types=1);

namespace WapplerSystems\ZabbixClient\Tests\Unit\Operation;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;
use WapplerSystems\ZabbixClient\Operation\GetResponseTime;
use WapplerSystems\ZabbixClient\Operation\GetRobotsTxtStatus;
use WapplerSystems\ZabbixClient\Operation\GetSitemapStatus;
use WapplerSystems\ZabbixClient\Operation\GetSSLCertificateExpiry;
use WapplerSystems\ZabbixClient\Operation\HasScriptExecutionInPublicDirs;
use WapplerSystems\ZabbixClient\Service\SiteUrlGuard;

/**
 * The URL based operations only request configured sites. None of these tests opens a connection:
 * rejected URLs fail before, accepted ones end in a stubbed fetch().
 */
class SiteUrlOperationsTest extends UnitTestCase
{
    public static ?SiteUrlGuard $guard = null;

    /**
     * @var list<string>
     */
    public static array $fetchedUrls = [];

    protected function setUp(): void
    {
        parent::setUp();
        $siteFinder = $this->createMock(SiteFinder::class);
        $siteFinder->method('getAllSites')->willReturn([
            'main' => new Site('main', 1, [
                'base' => 'https://www.example.org/',
                'languages' => [
                    ['languageId' => 0, 'title' => 'English', 'locale' => 'en_US.UTF-8', 'base' => '/'],
                ],
            ]),
        ]);
        self::$guard = new SiteUrlGuard($siteFinder);
        self::$fetchedUrls = [];
    }

    protected function tearDown(): void
    {
        self::$guard = null;
        parent::tearDown();
    }

    public static function foreignUrlDataProvider(): array
    {
        return [
            'absolute file path' => ['/etc/passwd'],
            'file scheme' => ['file:///etc/passwd'],
            'php filter' => ['php://filter/convert.base64-encode/resource=/etc/passwd'],
            'other host' => ['https://evil.example.com/robots.txt'],
            'internal address' => ['http://169.254.169.254/latest/meta-data/'],
            'other port of site host' => ['http://www.example.org:6379/'],
            'array' => [['https://www.example.org/']],
        ];
    }

    private function createRobotsOperation(): GetRobotsTxtStatus
    {
        return new class extends GetRobotsTxtStatus {
            protected function getSiteUrlGuard(): SiteUrlGuard
            {
                return SiteUrlOperationsTest::$guard;
            }

            protected function fetch(string $url, SiteUrlGuard $guard): string|false
            {
                SiteUrlOperationsTest::$fetchedUrls[] = $url;
                return "User-agent: *\nDisallow: /\n";
            }
        };
    }

    private function createSitemapOperation(): GetSitemapStatus
    {
        return new class extends GetSitemapStatus {
            protected function getSiteUrlGuard(): SiteUrlGuard
            {
                return SiteUrlOperationsTest::$guard;
            }

            protected function fetch(string $url, SiteUrlGuard $guard): string|false
            {
                SiteUrlOperationsTest::$fetchedUrls[] = $url;
                return '<urlset><url><loc>a</loc></url><url><loc>b</loc></url></urlset>';
            }
        };
    }

    #[Test]
    #[DataProvider('foreignUrlDataProvider')]
    public function robotsTxtStatusRejectsForeignUrls(mixed $url): void
    {
        $result = $this->createRobotsOperation()->execute(['url' => $url]);
        self::assertFalse($result->isSuccessful());
        self::assertSame([], self::$fetchedUrls);
    }

    #[Test]
    #[DataProvider('foreignUrlDataProvider')]
    public function sitemapStatusRejectsForeignUrls(mixed $url): void
    {
        $result = $this->createSitemapOperation()->execute(['url' => $url]);
        self::assertFalse($result->isSuccessful());
        self::assertSame([], self::$fetchedUrls);
    }

    #[Test]
    public function robotsTxtStatusUsesSiteBaseByDefault(): void
    {
        $result = $this->createRobotsOperation()->execute();
        self::assertTrue($result->isSuccessful());
        self::assertTrue($result->getValue()['blockingAll']);
        self::assertSame(['https://www.example.org/robots.txt'], self::$fetchedUrls);
    }

    #[Test]
    public function sitemapStatusAcceptsUrlOfConfiguredSite(): void
    {
        $result = $this->createSitemapOperation()->execute(['url' => 'https://www.example.org/sitemap.xml?page=1']);
        self::assertTrue($result->isSuccessful());
        self::assertSame(2, $result->getValue()['urlCount']);
        self::assertSame(['https://www.example.org/sitemap.xml?page=1'], self::$fetchedUrls);
    }

    #[Test]
    #[DataProvider('foreignUrlDataProvider')]
    public function responseTimeRejectsForeignUrls(mixed $url): void
    {
        $operation = new class extends GetResponseTime {
            protected function getSiteUrlGuard(): SiteUrlGuard
            {
                return SiteUrlOperationsTest::$guard;
            }
        };
        $result = $operation->execute(['url' => $url]);
        self::assertFalse($result->isSuccessful());
        self::assertStringContainsString('configured site', (string)$result->getValue());
    }

    public static function invalidDomainDataProvider(): array
    {
        return [
            'host with port' => ['www.example.org:22'],
            'host with path' => ['www.example.org/x'],
            'url' => ['https://www.example.org'],
            'internal host with port' => ['127.0.0.1:6379'],
            'not configured' => ['evil.example.com'],
            'loopback' => ['localhost'],
            'array' => [['www.example.org']],
            'empty' => [''],
        ];
    }

    #[Test]
    #[DataProvider('invalidDomainDataProvider')]
    public function sslCertificateExpiryRejectsDomainsOutsideTheSites(mixed $domain): void
    {
        $operation = new class extends GetSSLCertificateExpiry {
            public array $connected = [];

            protected function getSiteUrlGuard(): SiteUrlGuard
            {
                return SiteUrlOperationsTest::$guard;
            }

            protected function getCertificateExpiryDays(string $domain): int|string
            {
                $this->connected[] = $domain;
                return 42;
            }
        };
        $result = $operation->execute(['domain' => $domain]);
        self::assertFalse($result->isSuccessful());
        self::assertSame([], $operation->connected);
    }

    #[Test]
    public function sslCertificateExpiryAcceptsSiteHost(): void
    {
        $operation = new class extends GetSSLCertificateExpiry {
            protected function getSiteUrlGuard(): SiteUrlGuard
            {
                return SiteUrlOperationsTest::$guard;
            }

            protected function getCertificateExpiryDays(string $domain): int|string
            {
                return 42;
            }
        };
        $result = $operation->execute(['domain' => 'www.example.org']);
        self::assertTrue($result->isSuccessful());
        self::assertSame(['www.example.org' => 42], $result->getValue());
    }

    #[Test]
    #[DataProvider('foreignUrlDataProvider')]
    public function scriptExecutionCheckRejectsForeignUrls(mixed $url): void
    {
        $operation = new class extends HasScriptExecutionInPublicDirs {
            protected function getSiteUrlGuard(): SiteUrlGuard
            {
                return SiteUrlOperationsTest::$guard;
            }

            protected function fetch(string $url): ?array
            {
                SiteUrlOperationsTest::$fetchedUrls[] = $url;
                return null;
            }
        };
        $result = $operation->execute(['url' => $url]);
        self::assertFalse($result->isSuccessful());
        self::assertSame([], self::$fetchedUrls);
    }
}
