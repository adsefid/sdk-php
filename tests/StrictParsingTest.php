<?php

declare(strict_types=1);

namespace Adsefid\Sdk\Tests;

use Adsefid\Sdk\Exceptions\AdsefidApiException;
use Adsefid\Sdk\Exceptions\AdsefidRateLimitException;
use Adsefid\Sdk\Exceptions\AdsefidTransportException;
use Adsefid\Sdk\Exceptions\AdsefidValidationException;
use Adsefid\Sdk\Exceptions\AdsefidWebhookVerificationException;
use Adsefid\Sdk\AdsefidClient;
use Adsefid\Sdk\Models\Messenger\CancelMessengerRequest;
use Adsefid\Sdk\Models\Messenger\GetMessengerStatusRequest;
use Adsefid\Sdk\Models\Sms\CancelSmsRequest;
use Adsefid\Sdk\Models\Sms\GetReceivedSmsRequest;
use Adsefid\Sdk\Models\Sms\GetSmsStatusRequest;
use Adsefid\Sdk\Models\Sms\SendSingleSmsRequest;
use Adsefid\Sdk\Models\User\GetUserTemplatesRequest;
use Adsefid\Sdk\Tests\Support\Fixtures;
use Adsefid\Sdk\Tests\Support\TestClient;
use Adsefid\Sdk\Tests\Support\WebhookSigner;
use Adsefid\Sdk\Webhooks\WebhookEventTypes;
use Adsefid\Sdk\Webhooks\WebhookVerifier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class StrictParsingTest extends TestCase
{
    private const INVALID_DATETIMES = ['now', '', 'tomorrow', '2026-09-19', '2026-09-19T11:43:10', '2026-09-19T11:43:10.12345678Z'];

    /**
     * @return iterable<string, array{callable(AdsefidClient): mixed, string}>
     */
    public static function malformedDataProvider(): iterable
    {
        $calls = [
            'sms status' => [static fn (AdsefidClient $c) => $c->sms->getStatus(new GetSmsStatusRequest(['m'])), 'receptors'],
            'messenger status' => [static fn (AdsefidClient $c) => $c->messenger->getStatus(new GetMessengerStatusRequest(['m'])), 'receptors'],
            'sms received' => [static fn (AdsefidClient $c) => $c->sms->getReceived(new GetReceivedSmsRequest('3000')), 'messages'],
            'templates' => [static fn (AdsefidClient $c) => $c->user->getTemplates(new GetUserTemplatesRequest()), 'items'],
        ];

        foreach ($calls as $name => [$call, $list]) {
            yield $name . ' missing list' => [$call, '{}'];
            yield $name . ' list is a scalar' => [$call, sprintf('{"%s":"x"}', $list)];
            yield $name . ' list entry is a scalar' => [$call, sprintf('{"%s":["x"],"total":1}', $list)];
        }

        yield 'templates missing total' => [$calls['templates'][0], '{"items":[]}'];
        yield 'sms received string field is a number' => [$calls['sms received'][0], '{"messages":[{"message":5,"line_number":"1","receive_date":"2026-04-04T09:32:01Z","sender":"s"}]}'];
        yield 'templates total is a string' => [$calls['templates'][0], '{"items":[],"total":"3"}'];

        $cancels = [
            'sms cancel' => static fn (AdsefidClient $c) => $c->sms->cancel(new CancelSmsRequest(['m'])),
            'messenger cancel' => static fn (AdsefidClient $c) => $c->messenger->cancel(new CancelMessengerRequest(['m'])),
        ];

        foreach ($cancels as $name => $call) {
            yield $name . ' missing cancelled list' => [$call, '{"failed_to_cancel":[]}'];
            yield $name . ' missing failed list' => [$call, '{"cancelled_messages":[]}'];
            yield $name . ' wrong type' => [$call, '{"cancelled_messages":1,"failed_to_cancel":[]}'];
        }
    }

    /**
     * @param callable(AdsefidClient): mixed $call
     */
    #[DataProvider('malformedDataProvider')]
    public function testAMalformedSuccessBodyIsATransportException(callable $call, string $data): void
    {
        [$client] = TestClient::respondingWith('{"status":"success","data":' . $data . '}');

        $this->expectException(AdsefidTransportException::class);
        $call($client);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badCountsProvider(): iterable
    {
        yield 'counts missing' => ['unset'];
        yield 'counts string value' => ['{"2000":"1"}'];
        yield 'counts non-integer code' => ['{"ok":1}'];
        yield 'counts scalar' => ['5'];
    }

    #[DataProvider('badCountsProvider')]
    public function testBadCountsAreATransportException(string $counts): void
    {
        $data = Fixtures::json('envelopes/sms.send_bulk.partial_success.json');
        self::assertIsArray($data['data']);
        if ($counts === 'unset') {
            unset($data['data']['counts']);
        } else {
            $data['data']['counts'] = json_decode($counts);
        }

        [$client] = TestClient::respondingWith(json_encode($data, JSON_THROW_ON_ERROR));

        $this->expectException(AdsefidTransportException::class);
        $client->sms->sendBulk(new \Adsefid\Sdk\Models\Sms\SendBulkSmsRequest([new \Adsefid\Sdk\Models\Sms\BulkSmsReceptor('a')], 'm', '3000'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidDatetimeProvider(): iterable
    {
        foreach (self::INVALID_DATETIMES as $value) {
            yield sprintf('"%s"', $value) => [$value];
        }
    }

    #[DataProvider('invalidDatetimeProvider')]
    public function testANonRfc3339DatetimeIsATransportException(string $value): void
    {
        $body = ['messages' => [['message' => 'm', 'line_number' => '1', 'receive_date' => $value, 'sender' => 's']]];
        [$client] = TestClient::respondingWith(json_encode(['status' => 'success', 'data' => $body], JSON_THROW_ON_ERROR));

        $this->expectException(AdsefidTransportException::class);
        $client->sms->getReceived(new GetReceivedSmsRequest('3000'));
    }

    public function testSevenFractionalDigitsStillParse(): void
    {
        $body = ['messages' => [['message' => 'm', 'line_number' => '1', 'receive_date' => '2026-09-19T11:43:10.4030292+03:30', 'sender' => 's']]];
        [$client] = TestClient::respondingWith(json_encode(['status' => 'success', 'data' => $body], JSON_THROW_ON_ERROR));

        $result = $client->sms->getReceived(new GetReceivedSmsRequest('3000'));

        self::assertSame('2026-09-19T11:43:10+03:30', $result->messages[0]->receiveDate->format(DATE_ATOM));
    }

    #[DataProvider('invalidDatetimeProvider')]
    public function testAWebhookWithANonRfc3339DatetimeIsRejected(string $value): void
    {
        /** @var array{secret: string} $vector */
        $vector = Fixtures::json('webhooks/signature_vector.json');
        $body = json_encode([
            'id' => 'e1',
            'type' => WebhookEventTypes::RECEIVE,
            'occurred_at' => $value,
            'attempt' => 1,
            'version' => '1',
            'data' => [],
        ], JSON_THROW_ON_ERROR);
        $timestamp = WebhookSigner::now();

        $this->expectException(AdsefidWebhookVerificationException::class);
        (new WebhookVerifier($vector['secret']))->verifyAndParse($body, WebhookSigner::sign($vector['secret'], $timestamp, $body), $timestamp);
    }

    /**
     * @return iterable<string, array{string, int, bool}>
     */
    public static function malformedErrorEnvelopeProvider(): iterable
    {
        yield 'missing code' => ['{"status":"error","error":{"name":"X"}}', 400, false];
        yield 'string code' => ['{"status":"error","error":{"code":"2024","name":"X"}}', 400, false];
        yield 'missing name' => ['{"status":"error","error":{"code":2024}}', 400, false];
        yield 'numeric name' => ['{"status":"error","error":{"code":2024,"name":5}}', 400, false];
        yield 'bare 429 with malformed envelope' => ['{"status":"error","error":{"name":"X"}}', 429, true];
    }

    #[DataProvider('malformedErrorEnvelopeProvider')]
    public function testAMalformedErrorEnvelopeCountsAsNoEnvelope(string $body, int $http, bool $rateLimited): void
    {
        [$client] = TestClient::respondingWith($body, $http);

        try {
            $client->user->getInfo();
            self::fail('expected an API exception');
        } catch (AdsefidApiException $exception) {
            self::assertSame($rateLimited, $exception instanceof AdsefidRateLimitException);
            self::assertSame($rateLimited ? 2036 : -1, $exception->rawCode);
            self::assertSame($rateLimited ? 'RATE_LIMITED' : 'UNKNOWN_ERROR', $exception->name);
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformedDetailsProvider(): iterable
    {
        yield 'field error without code' => ['{"errors":{"f":{"name":"X"}}}'];
        yield 'item error without index' => ['{"items":[{"errors":{}}]}'];
    }

    #[DataProvider('malformedDetailsProvider')]
    public function testMalformedDetailsKeepTheRealCode(string $details): void
    {
        [$client] = TestClient::respondingWith('{"status":"error","error":{"code":2024,"name":"INVALID_PARAMETER","details":' . $details . '}}', 400);

        try {
            $client->user->getInfo();
            self::fail('expected an API exception');
        } catch (AdsefidApiException $exception) {
            self::assertSame(2024, $exception->rawCode);
            self::assertSame('INVALID_PARAMETER', $exception->name);
            self::assertNull($exception->details);
        }
    }

    public function testInvalidUtf8InARequestIsAValidationException(): void
    {
        [$client, $http] = TestClient::respondingWith('{}');

        try {
            $client->sms->sendSingle(new SendSingleSmsRequest('a', '3000', "bad\xB1"));
            self::fail('expected a validation exception');
        } catch (AdsefidValidationException) {
            self::assertCount(0, $http->requests());
        }
    }

    public function testSinceKeepsFractionalSeconds(): void
    {
        [$client, $http] = TestClient::respondingWith('{"status":"success","data":{"messages":[]}}');

        $client->sms->getReceived(new GetReceivedSmsRequest('3000', since: new \DateTimeImmutable('2026-01-02T03:04:05.123456+03:30')));

        parse_str($http->only()->getUri()->getQuery(), $query);
        self::assertSame('2026-01-02T03:04:05.123456+03:30', $query['since']);
    }

    public function testDuplicateStatusIdsAreSentOnce(): void
    {
        $request = new GetSmsStatusRequest(['a', 'a', 'b'], ['x', 'x']);

        self::assertSame(['message_ids' => ['a', 'b'], 'local_ids' => ['x']], $request->toArray());
    }
}
