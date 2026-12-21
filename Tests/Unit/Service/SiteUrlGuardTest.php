<?php
declare(strict_types=1);

namespace WapplerSystems\ZabbixClient\Tests\Unit\Service;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;
use WapplerSystems\ZabbixClient\Exception\InvalidArgumentException;
use WapplerSystems\ZabbixClient\Service\SiteUrlGuard;

class SiteUrlGuardTest extends UnitTestCase
{
    protected function tearDown(): void
    {
        unset($GLOBALS['TYPO3_REQUEST']);
        parent::tearDown();
    }

    /**
     * @param list<array<string, mixed>> $siteConfigurations
     */
    private function createGuard(array $siteConfigurations): SiteUrlGuard
    {
        $sites = [];
        foreach ($siteConfigurations as $index => $configuration) {
            $configuration['languages'] ??= [
                ['languageId' => 0, 'title' => 'English', 'locale' => 'en_US.UTF-8', 'base' => '/'],
            ];
            // Base variants are resolved through the expression language, which needs the container.
            // The guard reads them from the raw configuration, so hand them in only there.
            $constructorConfiguration = $configuration;
            unset($constructorConfiguration['baseVariants']);
            $sites['site' . $index] = new class ('site' . $index, $index + 1, $constructorConfiguration, $configuration) extends Site {
                public function __construct(string $identifier, int $rootPageId, array $configuration, private array $variantTestConfiguration)
                {
                    parent::__construct($identifier, $rootPageId, $configuration);
                }

                public function getConfiguration(): array
                {
                    return $this->variantTestConfiguration;
                }
            };
        }
        $siteFinder = $this->createMock(SiteFinder::class);
        $siteFinder->method('getAllSites')->willReturn($sites);
        return new SiteUrlGuard($siteFinder);
    }

    private function createDefaultGuard(): SiteUrlGuard
    {
        return $this->createGuard([
            [
                'base' => 'https://www.example.org/',
                'baseVariants' => [
                    ['base' => 'https://stage.example.org:8443/', 'condition' => 'applicationContext == "Production/Staging"'],
                ],
                'languages' => [
                    ['languageId' => 0, 'title' => 'English', 'locale' => 'en_US.UTF-8', 'base' => '/'],
                    ['languageId' => 1, 'title' => 'Deutsch', 'locale' => 'de_DE.UTF-8', 'base' => 'https://www.example.de/'],
                ],
            ],
        ]);
    }

    public static function allowedUrlDataProvider(): array
    {
        return [
            'site base' => ['https://www.example.org/'],
            'site base, path and query' => ['https://www.example.org/robots.txt?x=1'],
            'http' => ['http://www.example.org/'],
            'upper case host' => ['https://WWW.Example.ORG/'],
            'explicit port 443' => ['https://www.example.org:443/'],
            'base variant with its port' => ['https://stage.example.org:8443/sitemap.xml'],
            'language base' => ['https://www.example.de/sitemap.xml'],
        ];
    }

    #[Test]
    #[DataProvider('allowedUrlDataProvider')]
    public function isAllowedUrlAcceptsConfiguredSites(string $url): void
    {
        self::assertTrue($this->createDefaultGuard()->isAllowedUrl($url));
    }

    public static function deniedUrlDataProvider(): array
    {
        return [
            'empty' => [''],
            'local path' => ['/etc/passwd'],
            'relative path' => ['../../LocalConfiguration.php'],
            'file scheme' => ['file:///etc/passwd'],
            'php stream wrapper' => ['php://filter/resource=/etc/passwd'],
            'phar' => ['phar:///tmp/x.phar/y'],
            'gopher' => ['gopher://www.example.org/'],
            'ftp' => ['ftp://www.example.org/'],
            'other host' => ['https://evil.example.com/'],
            'suffix of configured host' => ['https://www.example.org.evil.com/'],
            'loopback' => ['http://127.0.0.1/'],
            'metadata service' => ['http://169.254.169.254/latest/meta-data/'],
            'other port' => ['https://www.example.org:6379/'],
            'user info' => ['https://user:pass@www.example.org/'],
            'user info pointing elsewhere' => ['https://www.example.org@evil.example.com/'],
            'backslash trick' => ['https://evil.example.com\\@www.example.org/'],
            'whitespace' => [" https://www.example.org/"],
            'no scheme' => ['//www.example.org/'],
        ];
    }

    #[Test]
    #[DataProvider('deniedUrlDataProvider')]
    public function isAllowedUrlRejectsEverythingElse(string $url): void
    {
        self::assertFalse($this->createDefaultGuard()->isAllowedUrl($url));
    }

    #[Test]
    public function resolveUrlAppendsPathToFirstSiteBase(): void
    {
        self::assertSame(
            'https://www.example.org/robots.txt',
            $this->createDefaultGuard()->resolveUrl(null, 'robots.txt')
        );
    }

    #[Test]
    public function resolveUrlReturnsAllowedUrlUnchanged(): void
    {
        self::assertSame(
            'https://www.example.de/sitemap.xml',
            $this->createDefaultGuard()->resolveUrl('https://www.example.de/sitemap.xml', 'robots.txt')
        );
    }

    #[Test]
    public function resolveUrlRejectsForeignUrl(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->createDefaultGuard()->resolveUrl('file:///etc/passwd');
    }

    #[Test]
    public function resolveUrlRejectsNonStringUrl(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->createDefaultGuard()->resolveUrl(['https://www.example.org/']);
    }

    #[Test]
    public function resolveUrlFailsWithoutSites(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->createGuard([])->resolveUrl(null, 'robots.txt');
    }

    #[Test]
    public function isAllowedHostChecksHostAndPort(): void
    {
        $guard = $this->createDefaultGuard();
        self::assertTrue($guard->isAllowedHost('www.example.org'));
        self::assertTrue($guard->isAllowedHost('stage.example.org', 8443));
        self::assertFalse($guard->isAllowedHost('stage.example.org', 22));
        self::assertFalse($guard->isAllowedHost('localhost'));
    }

    #[Test]
    public function getRedirectOptionsRestrictsProtocolsAndHosts(): void
    {
        $options = $this->createDefaultGuard()->getRedirectOptions();
        self::assertSame(['http', 'https'], $options['protocols']);
        self::assertSame(5, $options['max']);

        $onRedirect = $options['on_redirect'];
        $onRedirect(null, null, new \TYPO3\CMS\Core\Http\Uri('https://www.example.de/'));

        $this->expectException(InvalidArgumentException::class);
        $onRedirect(null, null, new \TYPO3\CMS\Core\Http\Uri('http://127.0.0.1/'));
    }
}
