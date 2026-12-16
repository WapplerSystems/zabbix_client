<?php

declare(strict_types=1);

namespace WapplerSystems\ZabbixClient\Tests\Functional\Packagist;

/**
 * Talks to the shared WireMock server named by MOCK_BASE_URL. Packagist is mocked below the
 * "/packagist" path, so stubs of other APIs on the same server cannot collide.
 */
trait WireMockTrait
{
    protected static function mockBaseUrl(): string
    {
        return rtrim((string)getenv('MOCK_BASE_URL'), '/');
    }

    protected static function packagistMockUrl(): string
    {
        return self::mockBaseUrl() . '/packagist';
    }

    protected function skipWithoutMock(): void
    {
        if ((string)getenv('MOCK_BASE_URL') === '') {
            self::markTestSkipped('MOCK_BASE_URL is not set, no WireMock server available.');
        }
    }

    protected function resetMock(): void
    {
        $this->callMockAdmin('POST', '/__admin/mappings/reset');
        $this->callMockAdmin('DELETE', '/__admin/requests');
    }

    /**
     * @param array<string, mixed> $response
     */
    protected function stubMetadata(string $packageName, array $response, int $priority = 1): void
    {
        $this->callMockAdmin('POST', '/__admin/mappings', [
            'priority' => $priority,
            'request' => [
                'method' => 'GET',
                'urlPath' => '/packagist/p2/' . $packageName . '.json',
            ],
            'response' => $response,
        ]);
    }

    protected function stubAllMetadataMissing(): void
    {
        $this->callMockAdmin('POST', '/__admin/mappings', [
            'priority' => 10,
            'request' => [
                'method' => 'GET',
                'urlPathPattern' => '/packagist/p2/.*',
            ],
            'response' => [
                'status' => 404,
            ],
        ]);
    }

    protected function countMetadataRequests(string $packageName): int
    {
        $result = $this->callMockAdmin('POST', '/__admin/requests/count', [
            'method' => 'GET',
            'urlPath' => '/packagist/p2/' . $packageName . '.json',
        ]);

        return (int)($result['count'] ?? -1);
    }

    /**
     * @param list<array<string, string>> $releases
     * @return array<string, mixed>
     */
    protected static function metadataBody(string $packageName, array $releases): array
    {
        $entries = [];
        foreach ($releases as $index => $release) {
            $entries[] = $index === 0 ? ['name' => $packageName] + $release : $release;
        }

        return [
            'status' => 200,
            'headers' => [
                'Content-Type' => 'application/json',
            ],
            'jsonBody' => [
                'minified' => 'composer/2.0',
                'packages' => [
                    $packageName => $entries,
                ],
            ],
        ];
    }

    /**
     * @param array<string, mixed>|null $body
     * @return array<array-key, mixed>
     */
    private function callMockAdmin(string $method, string $path, ?array $body = null): array
    {
        $context = stream_context_create([
            'http' => [
                'method' => $method,
                'header' => 'Content-Type: application/json',
                'content' => $body === null ? '' : json_encode($body, JSON_THROW_ON_ERROR),
                'ignore_errors' => true,
            ],
        ]);
        $answer = file_get_contents(self::mockBaseUrl() . $path, false, $context);
        $decoded = is_string($answer) ? json_decode($answer, true) : null;

        return is_array($decoded) ? $decoded : [];
    }
}
