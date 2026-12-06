<?php

declare(strict_types=1);

namespace Adsefid\Sdk\Tests;

use Adsefid\Sdk\ClientConfig;
use Adsefid\Sdk\Exceptions\AdsefidValidationException;
use Adsefid\Sdk\Models\Messenger\GetMessengerStatusRequest;
use Adsefid\Sdk\Models\Sms\GetSmsStatusRequest;
use Adsefid\Sdk\Tests\Support\TestClient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ClientConfigTest extends TestCase
{
    public function testDefaults(): void
    {
        $config = new ClientConfig(apiKey: 'k');

        self::assertSame('https://api.adsefid.com', $config->baseUrl);
        self::assertStringStartsWith('adsefid-php/', $config->userAgent);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidUserAgentProvider(): iterable
    {
        yield 'empty' => [''];
        yield 'blank' => ['   '];
        yield 'newline' => ["bad\nagent"];
        yield 'carriage return' => ["bad\ragent"];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidBaseUrlProvider(): iterable
    {
        yield 'empty' => [''];
        yield 'blank' => ['   '];
        yield 'no scheme' => ['api.test'];
        yield 'relative path' => ['/relative'];
        yield 'non-http scheme' => ['ftp://api.test'];
    }

    #[DataProvider('invalidBaseUrlProvider')]
    public function testAnUnusableBaseUrlIsRejected(string $baseUrl): void
    {
        $this->expectException(AdsefidValidationException::class);
        new ClientConfig(apiKey: 'k', baseUrl: $baseUrl);
    }

    public function testAPlainHttpBaseUrlIsAccepted(): void
    {
        self::assertSame('http://localhost:8080', (new ClientConfig(apiKey: 'k', baseUrl: 'http://localhost:8080'))->baseUrl);
    }

    #[DataProvider('invalidUserAgentProvider')]
    public function testAnUnusableUserAgentIsRejected(string $userAgent): void
    {
        $this->expectException(AdsefidValidationException::class);
        new ClientConfig(apiKey: 'k', userAgent: $userAgent);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidApiKeyProvider(): iterable
    {
        yield 'newline' => ["key\nX-Injected: 1"];
        yield 'carriage return' => ["key\rX-Injected: 1"];
    }

    #[DataProvider('invalidApiKeyProvider')]
    public function testAnApiKeyWithALineBreakIsRejected(string $apiKey): void
    {
        try {
            new ClientConfig(apiKey: $apiKey);
            self::fail('expected a validation exception');
        } catch (AdsefidValidationException $exception) {
            self::assertSame('apiKey', $exception->field);
        }
    }

    public function testABlankApiKeyIsRejected(): void
    {
        $this->expectException(AdsefidValidationException::class);
        new ClientConfig(apiKey: '');
    }

    public function testTheClientRoutesThroughEachResource(): void
    {
        [$client, $http] = TestClient::build([
            TestClient::json(200, '{"status":"success","data":{"receptors":[]}}'),
            TestClient::json(200, '{"status":"success","data":{"receptors":[]}}'),
            TestClient::json(200, '{"status":"success","data":[]}'),
        ]);

        $client->sms->getStatus(new GetSmsStatusRequest(messageIds: ['m1']));
        $client->messenger->getStatus(new GetMessengerStatusRequest(messageIds: ['m1']));
        $client->user->getLines();

        self::assertSame(
            ['/v1/sms/status', '/v1/messenger/status', '/v1/user/lines'],
            array_map(
                static fn ($request) => $request->getUri()->getPath(),
                $http->requests(),
            ),
        );
    }

    public function testEveryRequestCarriesTheApiKeyAndUserAgent(): void
    {
        [$client, $http] = TestClient::respondingWithFixture('envelopes/user.get_info.success.json');

        $client->user->getInfo();

        $request = $http->only();
        self::assertSame(TestClient::API_KEY, $request->getHeaderLine('X-API-KEY'));
        // Never assert an exact version: it comes from installed package
        // metadata and reads as 0+unknown inside this repository.
        self::assertStringStartsWith('adsefid-php/', $request->getHeaderLine('User-Agent'));
        self::assertSame('application/json', $request->getHeaderLine('Accept'));
    }
}
