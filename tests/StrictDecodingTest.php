<?php

declare(strict_types=1);

namespace Adsefid\Sdk\Tests;

use Adsefid\Sdk\AdsefidClient;
use Adsefid\Sdk\ClientConfig;
use Adsefid\Sdk\Exceptions\AdsefidApiException;
use Adsefid\Sdk\Exceptions\AdsefidException;
use Adsefid\Sdk\Exceptions\AdsefidTransportException;
use Adsefid\Sdk\Exceptions\AdsefidValidationException;
use Adsefid\Sdk\Exceptions\AdsefidWebhookVerificationException;
use Adsefid\Sdk\Http\Transport;
use Adsefid\Sdk\Models\Messenger\CancelMessengerRequest;
use Adsefid\Sdk\Models\Messenger\SendBulkMessengerRequest;
use Adsefid\Sdk\Models\Messenger\BulkMessengerReceptor;
use Adsefid\Sdk\Models\Sms\BulkSmsReceptor;
use Adsefid\Sdk\Models\Sms\CancelSmsRequest;
use Adsefid\Sdk\Models\Sms\GetReceivedSmsRequest;
use Adsefid\Sdk\Models\Sms\GetSmsStatusRequest;
use Adsefid\Sdk\Models\Sms\P2PSmsMessage;
use Adsefid\Sdk\Models\Sms\SendBulkSmsRequest;
use Adsefid\Sdk\Models\Sms\SendP2PSmsRequest;
use Adsefid\Sdk\Models\Sms\SendSingleSmsRequest;
use Adsefid\Sdk\Support\Validator;
use Adsefid\Sdk\Support\Wire;
use Adsefid\Sdk\Tests\Support\Fixtures;
use Adsefid\Sdk\Tests\Support\RecordingHttpClient;
use Adsefid\Sdk\Tests\Support\TestClient;
use Adsefid\Sdk\Tests\Support\WebhookSigner;
use Adsefid\Sdk\Webhooks\WebhookVerifier;
use GuzzleHttp\Psr7\HttpFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class StrictDecodingTest extends TestCase
{
    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function rejectedWireValues(): iterable
    {
        yield 'int from numeric string' => [['k' => '1'], 'int'];
        yield 'int from float' => [['k' => 1.5], 'int'];
        yield 'string from int' => [['k' => 1], 'string'];
        yield 'string from float' => [['k' => 1.5], 'string'];
        yield 'float from numeric string' => [['k' => '1.5'], 'float'];
        yield 'nullable string from int' => [['k' => 1], 'nullableString'];
        yield 'date now' => [['k' => 'now'], 'date'];
        yield 'date digits' => [['k' => '1'], 'date'];
        yield 'date without offset' => [['k' => '2026-04-04T10:00:00'], 'date'];
        yield 'date rolled over' => [['k' => '2026-02-31T10:00:00Z'], 'date'];
        yield 'date trailing newline' => [['k' => "2026-04-04T10:00:00Z\n"], 'date'];
        yield 'date eight fractional digits' => [['k' => '2026-04-04T10:00:00.12345678Z'], 'date'];
    }

    /**
     * @param array<string, mixed> $data
     */
    #[DataProvider('rejectedWireValues')]
    public function testWireRejectsLooseValues(array $data, string $reader): void
    {
        $this->expectException(AdsefidTransportException::class);
        Wire::$reader($data, 'k');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function acceptedDates(): iterable
    {
        yield 'seven digits and offset' => ['2026-09-19T11:43:10.4030292+03:30'];
        yield 'utc designator' => ['2026-09-19T11:43:10Z'];
        yield 'negative offset' => ['2026-09-19T11:43:10-05:00'];
    }

    #[DataProvider('acceptedDates')]
    public function testWireAcceptsTheDocumentedDatetimeShapes(string $value): void
    {
        self::assertSame(2026, (int) Wire::date(['k' => $value], 'k')->format('Y'));
    }

    public function testANullableStringAcceptsAnAbsentKeyAndAnExplicitNull(): void
    {
        self::assertNull(Wire::nullableString(['k' => null], 'k'));
        self::assertNull(Wire::nullableString([], 'k'));
        self::assertSame('v', Wire::nullableString(['k' => 'v'], 'k'));
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function malformedErrorEnvelopes(): iterable
    {
        yield 'no code' => ['{"status":"error","error":{"name":"X"}}', 500];
        yield 'string code' => ['{"status":"error","error":{"code":"2001","name":"X"}}', 500];
        yield 'no name' => ['{"status":"error","error":{"code":2001}}', 500];
        yield 'bad details' => ['{"status":"error","error":{"code":2001,"name":"X","details":{"errors":{"f":{"code":"1","name":"N"}}}}}', 500];
        yield 'bad item index' => ['{"status":"error","error":{"code":2001,"name":"X","details":{"items":[{"index":"0","errors":{}}]}}}', 500];
    }

    #[DataProvider('malformedErrorEnvelopes')]
    public function testAMalformedErrorEnvelopeIsNotInventedIntoAnApiError(string $body, int $status): void
    {
        [$client] = TestClient::respondingWith($body, $status);

        try {
            $client->user->getInfo();
            self::fail('Expected an exception.');
        } catch (AdsefidApiException $e) {
            self::assertSame(-1, $e->rawCode);
            self::assertSame('UNKNOWN_ERROR', $e->name);
            self::assertSame($status, $e->httpStatusCode);
        }

        [$client] = TestClient::respondingWith($body, 200);
        $this->expectException(AdsefidTransportException::class);
        $client->user->getInfo();
    }

    public function testInvalidUtf8InARequestIsAValidationError(): void
    {
        [$client, $http] = TestClient::respondingWithFixture('envelopes/sms.send_single.success.json');

        try {
            $client->sms->sendSingle(new SendSingleSmsRequest('9891', '3000', "bad\xC3\x28"));
            self::fail('Expected a validation exception.');
        } catch (AdsefidValidationException) {
            self::assertSame(0, $http->count());
        }
    }

    public function testListTakingRequestsSendJsonListsWhateverTheKeys(): void
    {
        $lists = [
            (new CancelSmsRequest(array_unique(['a', 'a', 'b']), ['x' => 'c']))->toArray()['message_ids'],
            (new CancelSmsRequest(['a'], [5 => 'c']))->toArray()['local_ids'],
            (new CancelMessengerRequest(array_unique(['a', 'a', 'b'])))->toArray()['message_ids'],
            (new SendBulkSmsRequest([3 => new BulkSmsReceptor('a'), 7 => new BulkSmsReceptor('b')], 'm', '3000'))->toArray()['receptors'],
            (new SendP2PSmsRequest([3 => new P2PSmsMessage('a', 'x'), 7 => new P2PSmsMessage('b', 'y')], '3000'))->toArray()['messages'],
            (new SendBulkMessengerRequest([3 => new BulkMessengerReceptor('a'), 7 => new BulkMessengerReceptor('b')], 'm', 'p'))->toArray()['receptors'],
        ];

        foreach ($lists as $list) {
            self::assertStringStartsWith('[', (string) json_encode($list));
        }
    }

    public function testIdLookupDeduplicatesOnceAndValidatesTheDistinctIds(): void
    {
        self::assertSame(
            ['message_ids' => ['a', 'b'], 'local_ids' => ['a']],
            Validator::idLookup(['a', 'b', 'a'], ['a', 'a'], 3),
        );

        $this->expectException(AdsefidValidationException::class);
        Validator::idLookup(['a', 'b'], ['a', 'b'], 3);
    }

    public function testIdLookupRequiresAtLeastOneId(): void
    {
        $this->expectException(AdsefidValidationException::class);
        Validator::idLookup([], [], 2000);
    }

    public function testStatusQueryBodyIsDeduplicatedWithTheSharedMethodConstant(): void
    {
        [$client, $http] = TestClient::respondingWithFixture('envelopes/sms.get_status.success.json');

        $client->sms->getStatus(new GetSmsStatusRequest(['a', 'a', 'b'], ['x', 'x']));

        self::assertSame(Transport::METHOD_QUERY, $http->only()->getMethod());
        self::assertSame(['message_ids' => ['a', 'b'], 'local_ids' => ['x']], json_decode((string) $http->only()->getBody(), true));
    }

    /**
     * @return iterable<string, array{int, bool}>
     */
    public static function getTargetLengths(): iterable
    {
        yield '8000 is accepted' => [Transport::MAX_REQUEST_TARGET_LENGTH, true];
        yield '8001 is refused' => [Transport::MAX_REQUEST_TARGET_LENGTH + 1, false];
    }

    #[DataProvider('getTargetLengths')]
    public function testAGetTargetOverTheLimitIsRefusedLocally(int $targetLength, bool $accepted): void
    {
        $prefix = '/v1/sms/receive?line_number=';
        [$client, $http] = TestClient::respondingWith('{"status":"success","data":{"messages":[]}}');
        $request = new GetReceivedSmsRequest(str_repeat('a', $targetLength - strlen($prefix)));

        if ($accepted) {
            $client->sms->getReceived($request);
            self::assertSame($targetLength, strlen($http->only()->getUri()->getPath() . '?' . $http->only()->getUri()->getQuery()));

            return;
        }

        try {
            $client->sms->getReceived($request);
            self::fail('Expected a validation exception.');
        } catch (AdsefidValidationException) {
            self::assertSame(0, $http->count());
        }
    }

    public function testABaseUrlPathIsKeptOnAGet(): void
    {
        $http = new RecordingHttpClient([TestClient::json(200, '{"status":"success","data":{"messages":[]}}')]);
        $factory = new HttpFactory();
        $client = new AdsefidClient(new ClientConfig('k', 'https://api.test/webservice/api/'), $http, $factory, $factory);

        $client->sms->getReceived(new GetReceivedSmsRequest('3000'));

        self::assertSame('https://api.test/webservice/api/v1/sms/receive?line_number=3000', (string) $http->only()->getUri());
    }

    /**
     * @return iterable<string, array{string, \Closure(array<string, mixed>): array<string, mixed>}>
     */
    public static function webhookMutations(): iterable
    {
        yield 'junk occurred_at' => ['status.body.json', static fn (array $p): array => [...$p, 'occurred_at' => 'now']];
        yield 'attempt as string' => ['status.body.json', static fn (array $p): array => [...$p, 'attempt' => '1']];
        yield 'junk delivery_time' => ['status.body.json', static function (array $p): array {
            $p['data'][0]['delivery_time'] = '1';

            return $p;
        }];
        yield 'status_delivery as string' => ['status.body.json', static function (array $p): array {
            $p['data'][0]['status_delivery'] = '1002';

            return $p;
        }];
        yield 'messenger junk occurred_at' => ['messenger_status.body.json', static fn (array $p): array => [...$p, 'occurred_at' => '2026-04-04']];
        yield 'junk receive_date' => ['receive.body.json', static function (array $p): array {
            $p['data'][0]['receive_date'] = 'tomorrow';

            return $p;
        }];
        yield 'receive id as string' => ['receive.body.json', static function (array $p): array {
            $p['data'][0]['id'] = '7';

            return $p;
        }];
        yield 'data as object' => ['receive.body.json', static fn (array $p): array => [...$p, 'data' => ['a' => $p['data'][0]]]];
    }

    /**
     * @param \Closure(array<string, mixed>): array<string, mixed> $mutate
     */
    #[DataProvider('webhookMutations')]
    public function testMutatedWebhookBodiesAreRejectedAsVerificationErrors(string $fixture, \Closure $mutate): void
    {
        $secret = base64_encode(str_repeat('k', 32));
        /** @var array<string, mixed> $payload */
        $payload = Fixtures::json('webhooks/' . $fixture);
        $body = (string) json_encode($mutate($payload));
        $timestamp = WebhookSigner::now();

        $this->expectException(AdsefidWebhookVerificationException::class);
        (new WebhookVerifier($secret))->verifyAndParse($body, WebhookSigner::sign($secret, $timestamp, $body), $timestamp);
    }

    public function testEveryWebhookFixtureStillParsesAfterStrictening(): void
    {
        $secret = base64_encode(str_repeat('k', 32));
        foreach (['status', 'messenger_status', 'receive'] as $name) {
            $body = Fixtures::bytes("webhooks/$name.body.json");
            $timestamp = WebhookSigner::now();

            $event = (new WebhookVerifier($secret))->verifyAndParse($body, WebhookSigner::sign($secret, $timestamp, $body), $timestamp);
            self::assertNotSame('', $event->id);
        }
    }

    public function testTheSdkExceptionRootCoversAnyDecodeFailure(): void
    {
        [$client] = TestClient::respondingWith('{"status":"success","data":{"name":1}}');

        $this->expectException(AdsefidException::class);
        $client->user->getInfo();
    }
}
