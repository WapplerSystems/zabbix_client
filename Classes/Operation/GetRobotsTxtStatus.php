<?php

namespace WapplerSystems\ZabbixClient\Operation;

/**
 * This file is part of the "zabbix_client" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

use TYPO3\CMS\Core\SingletonInterface;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use WapplerSystems\ZabbixClient\Attribute\MonitoringOperation;
use WapplerSystems\ZabbixClient\Exception\InvalidArgumentException;
use WapplerSystems\ZabbixClient\OperationResult;
use WapplerSystems\ZabbixClient\Service\SiteUrlGuard;

#[MonitoringOperation('GetRobotsTxtStatus')]
class GetRobotsTxtStatus implements IOperation, SingletonInterface
{
    public function execute(array $parameter = []): OperationResult
    {
        try {
            $guard = $this->getSiteUrlGuard();
            try {
                $url = $guard->resolveUrl($parameter['url'] ?? null, 'robots.txt');
            } catch (InvalidArgumentException $e) {
                return new OperationResult(false, $e->getMessage());
            }

            $content = $this->fetch($url, $guard);

            if ($content === false) {
                return new OperationResult(true, [
                    'accessible' => false,
                    'blockingAll' => false,
                    'content' => '',
                ]);
            }

            // Check if robots.txt blocks all crawlers
            $blockingAll = false;
            $lines = explode("\n", $content);
            $inUserAgentAll = false;

            foreach ($lines as $line) {
                $line = trim($line);
                if (preg_match('/^User-agent:\s*\*\s*$/i', $line)) {
                    $inUserAgentAll = true;
                } elseif (preg_match('/^User-agent:/i', $line)) {
                    $inUserAgentAll = false;
                } elseif ($inUserAgentAll && preg_match('/^Disallow:\s*\/\s*$/i', $line)) {
                    $blockingAll = true;
                    break;
                }
            }

            return new OperationResult(true, [
                'accessible' => true,
                'blockingAll' => $blockingAll,
                'content' => substr($content, 0, 500),
            ]);
        } catch (\Throwable $e) {
            return new OperationResult(false, 'Error checking robots.txt: ' . $e->getMessage());
        }
    }

    protected function getSiteUrlGuard(): SiteUrlGuard
    {
        return GeneralUtility::makeInstance(SiteUrlGuard::class);
    }

    /**
     * Returns the body of a successful response, false otherwise. Redirects are only
     * followed to configured site hosts.
     */
    protected function fetch(string $url, SiteUrlGuard $guard): string|false
    {
        try {
            $response = GeneralUtility::makeInstance(RequestFactory::class)->request($url, 'GET', [
                'timeout' => 10,
                'http_errors' => false,
                'allow_redirects' => $guard->getRedirectOptions(),
            ]);
        } catch (\Throwable) {
            return false;
        }
        if ($response->getStatusCode() < 200 || $response->getStatusCode() >= 300) {
            return false;
        }
        return (string)$response->getBody();
    }
}
