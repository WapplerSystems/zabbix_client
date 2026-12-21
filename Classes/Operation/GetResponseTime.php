<?php

namespace WapplerSystems\ZabbixClient\Operation;

/**
 * This file is part of the "zabbix_client" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

use TYPO3\CMS\Core\SingletonInterface;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use WapplerSystems\ZabbixClient\Attribute\MonitoringOperation;
use WapplerSystems\ZabbixClient\Exception\InvalidArgumentException;
use WapplerSystems\ZabbixClient\OperationResult;
use WapplerSystems\ZabbixClient\Service\SiteUrlGuard;

/**
 * Measures the response time of a site. Optional parameter "url": an http(s) URL of a configured
 * site (default: base of the first site). Redirects are followed up to MAX_REDIRECTS times, and
 * only to configured site hosts.
 *
 * Certificates are deliberately not verified: the operation measures timing, certificate validity
 * is covered by GetSSLCertificateExpiry.
 */
#[MonitoringOperation('GetResponseTime')]
class GetResponseTime implements IOperation, SingletonInterface
{
    protected const MAX_REDIRECTS = 5;

    public function execute(array $parameter = []): OperationResult
    {
        $guard = $this->getSiteUrlGuard();
        try {
            $url = $guard->resolveUrl($parameter['url'] ?? null);
        } catch (InvalidArgumentException $e) {
            return new OperationResult(false, $e->getMessage());
        }

        if (function_exists('curl_init')) {
            return $this->measureWithCurl($url, $guard);
        }

        return $this->measureWithFileGetContents($url, $guard);
    }

    protected function getSiteUrlGuard(): SiteUrlGuard
    {
        return GeneralUtility::makeInstance(SiteUrlGuard::class);
    }

    private function measureWithCurl(string $url, SiteUrlGuard $guard): OperationResult
    {
        $requestedUrl = $url;
        $startTime = microtime(true);
        for ($redirects = 0; ; $redirects++) {
            $ch = curl_init();
            curl_setopt_array($ch, [
                CURLOPT_URL => $url,
                CURLOPT_RETURNTRANSFER => true,
                // Redirects are followed below, each target is checked first
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                CURLOPT_TIMEOUT => 10,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_SSL_VERIFYHOST => 0,
                CURLOPT_USERAGENT => 'TYPO3 ZabbixClient Monitor',
            ]);

            $response = curl_exec($ch);
            $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $redirectUrl = (string)curl_getinfo($ch, CURLINFO_REDIRECT_URL);
            $error = curl_error($ch);
            // No curl_close(): the handle is an object since PHP 8.0, freed when it goes out
            // of scope, and calling it is deprecated as of PHP 8.5.

            if ($response === false) {
                return new OperationResult(false, 'cURL error: ' . $error);
            }
            if ($redirectUrl === '' || $httpCode < 300 || $httpCode >= 400 || $redirects >= self::MAX_REDIRECTS) {
                break;
            }
            if (!$guard->isAllowedUrl($redirectUrl)) {
                return new OperationResult(false, 'Redirect to a host outside the configured sites');
            }
            $url = $redirectUrl;
        }
        $endTime = microtime(true);

        $responseTimeMs = round(($endTime - $startTime) * 1000, 2);

        return new OperationResult(true, [
            'url' => $requestedUrl,
            'responseTimeMs' => $responseTimeMs,
            'httpCode' => $httpCode,
        ]);
    }

    private function measureWithFileGetContents(string $url, SiteUrlGuard $guard): OperationResult
    {
        $context = stream_context_create([
            'http' => [
                'timeout' => 10,
                // Redirects are followed below, each target is checked first
                'follow_location' => 0,
                'ignore_errors' => true,
                'user_agent' => 'TYPO3 ZabbixClient Monitor',
            ],
            'ssl' => [
                'verify_peer' => false,
                'verify_peer_name' => false,
            ],
        ]);

        $requestedUrl = $url;
        $startTime = microtime(true);
        $httpCode = 0;
        for ($redirects = 0; ; $redirects++) {
            // Read through a handle so the response headers can be taken from the stream
            // metadata. The $http_response_header variable would be the shorter route, but it
            // is deprecated as of PHP 8.4 - and merely naming it already emits the notice -
            // while its replacement http_get_last_response_headers() would raise the
            // requirement to PHP 8.4.
            // Only http(s) URLs reach this point, see SiteUrlGuard::isAllowedUrl().
            $handle = @fopen($url, 'r', false, $context);
            if ($handle === false) {
                return new OperationResult(false, 'Could not connect to URL: ' . $requestedUrl);
            }
            $metaData = stream_get_meta_data($handle);
            $headers = $metaData['wrapper_data'] ?? [];
            stream_get_contents($handle);
            fclose($handle);

            $location = '';
            foreach ($headers as $header) {
                if (preg_match('/^HTTP\/\d+\.?\d*\s+(\d+)/', (string)$header, $matches) === 1) {
                    $httpCode = (int)$matches[1];
                } elseif (preg_match('/^Location:\s*(\S+)/i', (string)$header, $matches) === 1) {
                    $location = $matches[1];
                }
            }

            if ($location === '' || $httpCode < 300 || $httpCode >= 400 || $redirects >= self::MAX_REDIRECTS) {
                break;
            }
            $location = $this->resolveLocation($url, $location);
            if (!$guard->isAllowedUrl($location)) {
                return new OperationResult(false, 'Redirect to a host outside the configured sites');
            }
            $url = $location;
        }
        $endTime = microtime(true);

        $responseTimeMs = round(($endTime - $startTime) * 1000, 2);

        return new OperationResult(true, [
            'url' => $requestedUrl,
            'responseTimeMs' => $responseTimeMs,
            'httpCode' => $httpCode,
        ]);
    }

    private function resolveLocation(string $currentUrl, string $location): string
    {
        if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $location) === 1) {
            return $location;
        }
        $parts = parse_url($currentUrl);
        $origin = $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
        if (str_starts_with($location, '//')) {
            return $parts['scheme'] . ':' . $location;
        }
        if (str_starts_with($location, '/')) {
            return $origin . $location;
        }
        $path = $parts['path'] ?? '/';
        return $origin . substr($path, 0, (int)strrpos($path, '/') + 1) . $location;
    }
}
