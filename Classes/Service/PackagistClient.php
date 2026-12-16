<?php

declare(strict_types=1);

namespace WapplerSystems\ZabbixClient\Service;

use GuzzleHttp\Pool;
use GuzzleHttp\Promise\PromiseInterface;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Cache\Frontend\FrontendInterface;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Http\Client\GuzzleClientFactory;
use WapplerSystems\ZabbixClient\Exception\PackagistRequestException;
use WapplerSystems\ZabbixClient\Packagist\ReleaseList;

/**
 * Reads the stable releases of packages from the Packagist repository (or the mirror configured
 * as "packagist.repositoryUrl"). Only the release data is cached, for a day, so a Zabbix query
 * normally makes no request at all.
 */
final class PackagistClient
{
    private const CACHE_LIFETIME = 86400;
    private const CONCURRENCY = 8;
    private const TIMEOUT = 15;
    private const CONNECT_TIMEOUT = 5;

    public function __construct(
        private readonly GuzzleClientFactory $clientFactory,
        private readonly ExtensionConfiguration $extensionConfiguration,
        private readonly FrontendInterface $cache,
    ) {
    }

    /**
     * @param list<string> $packageNames
     * @return array{releases: array<string, ReleaseList>, missing: list<string>, failed: array<string, string>}
     *         "missing" are packages Packagist does not know (private or path packages)
     */
    public function fetchReleases(array $packageNames): array
    {
        $result = [
            'releases' => [],
            'missing' => [],
            'failed' => [],
        ];
        $pending = [];
        foreach ($packageNames as $name) {
            $cached = $this->cache->get($this->cacheIdentifier($name));
            if (!is_array($cached)) {
                $pending[] = $name;
                continue;
            }
            $this->addToResult($result, $name, $cached);
        }
        if ($pending === []) {
            return $result;
        }

        $client = $this->clientFactory->getClient();
        $requests = function () use ($client, $pending): \Generator {
            foreach ($pending as $name) {
                yield $name => fn(): PromiseInterface => $client->getAsync($this->metadataUrl($name), [
                    'http_errors' => false,
                    'timeout' => self::TIMEOUT,
                    'connect_timeout' => self::CONNECT_TIMEOUT,
                ]);
            }
        };
        $settle = function (mixed $outcome, string $name) use (&$result): void {
            try {
                $entry = $this->toCacheEntry($name, $outcome);
            } catch (PackagistRequestException $exception) {
                $result['failed'][$name] = $exception->getMessage();
                return;
            }
            $this->cache->set($this->cacheIdentifier($name), $entry, [], self::CACHE_LIFETIME);
            $this->addToResult($result, $name, $entry);
        };
        (new Pool($client, $requests(), [
            'concurrency' => self::CONCURRENCY,
            'fulfilled' => $settle,
            'rejected' => $settle,
        ]))->promise()->wait();

        return $result;
    }

    /**
     * @param mixed $outcome the response, or the reason the request failed
     * @return array{missing: bool, releases: list<array{version: string, time: int}>, abandoned: bool, replacement: ?string}
     */
    private function toCacheEntry(string $name, mixed $outcome): array
    {
        $response = $outcome;
        if (!$response instanceof ResponseInterface) {
            throw new PackagistRequestException(
                sprintf('Request for %s failed: %s', $name, $outcome instanceof \Throwable ? $outcome->getMessage() : 'no response'),
                1797432053
            );
        }
        if ($response->getStatusCode() === 404) {
            return [
                'missing' => true,
                'releases' => [],
                'abandoned' => false,
                'replacement' => null,
            ];
        }
        $metadata = json_decode((string)$response->getBody(), true);
        if ($response->getStatusCode() !== 200 || !is_array($metadata)) {
            throw new PackagistRequestException(
                sprintf('Packagist answered %d for %s', $response->getStatusCode(), $name),
                1797432075
            );
        }

        $releaseList = ReleaseList::fromMetadata($metadata, $name);

        return [
            'missing' => false,
            'releases' => $releaseList->releases,
            'abandoned' => $releaseList->abandoned,
            'replacement' => $releaseList->replacement,
        ];
    }

    /**
     * @param array{releases: array<string, ReleaseList>, missing: list<string>, failed: array<string, string>} $result
     * @param array<array-key, mixed> $entry
     */
    private function addToResult(array &$result, string $name, array $entry): void
    {
        if (($entry['missing'] ?? false) === true) {
            $result['missing'][] = $name;
            return;
        }
        $replacement = $entry['replacement'] ?? null;
        $result['releases'][$name] = new ReleaseList(
            is_array($entry['releases'] ?? null) ? $entry['releases'] : [],
            ($entry['abandoned'] ?? false) === true,
            is_string($replacement) ? $replacement : null,
        );
    }

    private function metadataUrl(string $name): string
    {
        return $this->repositoryUrl() . '/p2/' . $name . '.json';
    }

    private function repositoryUrl(): string
    {
        try {
            $url = (string)($this->extensionConfiguration->get('zabbix_client', 'packagist/repositoryUrl') ?? '');
        } catch (\Throwable) {
            $url = '';
        }

        return rtrim($url !== '' ? $url : 'https://repo.packagist.org', '/');
    }

    private function cacheIdentifier(string $name): string
    {
        return 'releases_' . sha1($this->repositoryUrl() . '|' . $name);
    }
}
