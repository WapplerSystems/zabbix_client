<?php
declare(strict_types=1);

namespace WapplerSystems\ZabbixClient\Service;

/**
 * This file is part of the "zabbix_client" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

use Psr\Http\Message\UriInterface;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use WapplerSystems\ZabbixClient\Exception\InvalidArgumentException;

/**
 * Operations that request a URL only check the sites of this installation. The URL comes
 * either from the site configuration or, when passed as a parameter, must point to a host
 * configured as site base, base variant or language base.
 */
class SiteUrlGuard
{
    public const ALLOWED_SCHEMES = ['http', 'https'];

    /**
     * @var array<string, list<int>>|null host => ports configured for it
     */
    protected ?array $configuredHosts = null;

    public function __construct(
        protected readonly ?SiteFinder $siteFinder = null,
    ) {}

    /**
     * Returns the URL to request: the given one if it points to a configured site,
     * otherwise the base of the first site with $path appended.
     *
     * Only http(s) URLs of configured site hosts are returned, see isAllowedUrl().
     * @psalm-taint-escape ssrf
     * @psalm-taint-escape file
     *
     * @throws InvalidArgumentException
     */
    public function resolveUrl(mixed $url, string $path = ''): string
    {
        if ($url === null || $url === '') {
            $baseUrl = $this->getDefaultBaseUrl();
            if ($baseUrl === null) {
                throw new InvalidArgumentException('No site configuration with a usable base found', 1766300001);
            }
            return rtrim($baseUrl, '/') . '/' . ltrim($path, '/');
        }
        if (!is_string($url) || !$this->isAllowedUrl($url)) {
            throw new InvalidArgumentException(
                'Parameter "url" must be an http(s) URL of a configured site', 1766300002
            );
        }
        return $url;
    }

    public function isAllowedUrl(string $url): bool
    {
        if ($url === '' || preg_match('/[\x00-\x20\x7f\\\\]/', $url) === 1) {
            return false;
        }
        $parts = parse_url($url);
        if ($parts === false || !isset($parts['scheme'], $parts['host'])) {
            return false;
        }
        if (!in_array(strtolower($parts['scheme']), self::ALLOWED_SCHEMES, true)) {
            return false;
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }
        return $this->isAllowedHost($parts['host'], $parts['port'] ?? null);
    }

    public function isAllowedHost(string $host, ?int $port = null): bool
    {
        $host = strtolower($host);
        $hosts = $this->getAllowedHosts();
        if (!isset($hosts[$host])) {
            return false;
        }
        return $port === null || $port === 80 || $port === 443 || in_array($port, $hosts[$host], true);
    }

    /**
     * @return array<string, list<int>> lower-case host => explicitly configured ports
     */
    public function getAllowedHosts(): array
    {
        if ($this->configuredHosts !== null) {
            return $this->configuredHosts;
        }

        $hosts = [];
        foreach ($this->getSiteFinder()->getAllSites() as $site) {
            $bases = [$site->getBase()];
            $configuration = $site->getConfiguration();
            foreach ($configuration['baseVariants'] ?? [] as $variant) {
                if (is_array($variant) && is_string($variant['base'] ?? null)) {
                    $bases[] = new Uri($variant['base']);
                }
            }
            foreach ($site->getAllLanguages() as $language) {
                $bases[] = $language->getBase();
            }
            foreach ($configuration['languages'] ?? [] as $languageConfiguration) {
                foreach ($languageConfiguration['baseVariants'] ?? [] as $variant) {
                    if (is_array($variant) && is_string($variant['base'] ?? null)) {
                        $bases[] = new Uri($variant['base']);
                    }
                }
            }
            foreach ($bases as $base) {
                $this->addHost($hosts, $base);
            }
        }

        // Site bases without a host ("/") resolve against the host that was requested
        if ($hosts === []) {
            $requestUrl = $this->getRequestSiteUrl();
            if ($requestUrl !== null) {
                $this->addHost($hosts, new Uri($requestUrl));
            }
        }

        return $this->configuredHosts = $hosts;
    }

    /**
     * Guzzle "allow_redirects" option: follows at most $max redirects, only via http(s)
     * and only to configured site hosts.
     */
    public function getRedirectOptions(int $max = 5): array
    {
        return [
            'max' => $max,
            'protocols' => self::ALLOWED_SCHEMES,
            'strict' => false,
            'referer' => false,
            'on_redirect' => function ($request, $response, UriInterface $uri): void {
                if (!$this->isAllowedUrl((string)$uri)) {
                    throw new InvalidArgumentException('Redirect to a host outside the configured sites', 1766300003);
                }
            },
        ];
    }

    /**
     * Base URL of the first site. A base without host is completed with the requested host.
     */
    public function getDefaultBaseUrl(): ?string
    {
        $sites = $this->getSiteFinder()->getAllSites();
        $site = reset($sites);
        if ($site === false) {
            return null;
        }
        $base = $site->getBase();
        if ($base->getHost() !== '') {
            return (string)$base->withScheme($base->getScheme() ?: 'https');
        }
        $requestUrl = $this->getRequestSiteUrl();
        if ($requestUrl === null) {
            return null;
        }
        return rtrim($requestUrl, '/') . '/' . ltrim($base->getPath(), '/');
    }

    /**
     * Site URL (scheme, host and TYPO3 path) of the current request, if any.
     */
    public function getRequestSiteUrl(): ?string
    {
        $normalizedParams = ($GLOBALS['TYPO3_REQUEST'] ?? null)?->getAttribute('normalizedParams');
        if (!$normalizedParams instanceof NormalizedParams && !empty($_SERVER['HTTP_HOST'])) {
            // The host header has been checked against trustedHostsPattern by the core middleware
            $normalizedParams = NormalizedParams::createFromServerParams($_SERVER);
        }
        if ($normalizedParams instanceof NormalizedParams && $normalizedParams->getSiteUrl() !== '') {
            return $normalizedParams->getSiteUrl();
        }
        return null;
    }

    /**
     * @param array<string, list<int>> $hosts
     */
    protected function addHost(array &$hosts, UriInterface $base): void
    {
        $host = strtolower($base->getHost());
        if ($host === '') {
            return;
        }
        $hosts[$host] ??= [];
        $port = $base->getPort();
        if ($port !== null && !in_array($port, $hosts[$host], true)) {
            $hosts[$host][] = $port;
        }
    }

    protected function getSiteFinder(): SiteFinder
    {
        return $this->siteFinder ?? GeneralUtility::makeInstance(SiteFinder::class);
    }
}
