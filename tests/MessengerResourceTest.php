<?php

declare(strict_types=1);

namespace Adsefid\Sdk\Tests;

use Adsefid\Sdk\Enums\WebServiceResponseCode;
use Adsefid\Sdk\Exceptions\AdsefidValidationException;
use Adsefid\Sdk\Http\MultipartStreamBuilder;
use Adsefid\Sdk\Models\Messenger\BulkMessengerReceptor;
use Adsefid\Sdk\Models\Messenger\CancelMessengerRequest;
use Adsefid\Sdk\Models\Messenger\GetMessengerStatusRequest;
use Adsefid\Sdk\Models\Messenger\P2PMessengerReceptor;
use Adsefid\Sdk\Models\Messenger\SendBulkMessengerRequest;
use Adsefid\Sdk\Models\Messenger\SendP2PMessengerRequest;
use Adsefid\Sdk\Models\Messenger\SendSingleMessengerRequest;
use Adsefid\Sdk\Models\Messenger\SendTemplateMessengerRequest;
use Adsefid\Sdk\Models\Messenger\UploadMessengerFileRequest;
use Adsefid\Sdk\Tests\Support\TestClient;
use GuzzleHttp\Psr7\HttpFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MessengerResourceTest extends TestCase
{
    public function testSendSingleBuildsTheRequest(): void
    {
        [$client, $http] = TestClient::respondingWithFixture('envelopes/messenger.send_single.success.json');

        $client->messenger->sendSingle(new SendSingleMessengerRequest(
            message: 'hi',
            receptor: '98912xxxxxxx',
            profile: 'profile-1',
        ));

        $request = $http->only();
        self::assertSame('POST', $request->getMethod());
        self::assertSame('/v1/messenger/single', $request->getUri()->getPath());

        $body = json_decode((string) $request->getBody(), true);
        foreach (['file_id', 'send_time', 'local_id'] as $absent) {
            self::assertArrayNotHasKey($absent, $body);
        }
    }

    public function testBulkPartialSuccessIsNotAnError(): void
    {
        [$client, $http] = TestClient::respondingWithFixture('envelopes/messenger.send_bulk.partial_success.json');

        $result = $client->messenger->sendBulk(new SendBulkMessengerRequest(
            receptors: [new BulkMessengerReceptor('a'), new BulkMessengerReceptor('', '-bad')],
            message: 'm',
            profile: 'p',
        ));

        self::assertSame([1000, 2025], array_map(static fn ($item) => $item->statusCode, $result->receptors));
        self::assertSame(WebServiceResponseCode::ReceptorBlacklisted, $result->receptors[1]->errorCode);
        self::assertNull($result->receptors[1]->messageId);
        self::assertCount(2, json_decode((string) $http->only()->getBody(), true)['receptors']);
    }

    public function testP2pItemErrorsReachTheApi(): void
    {
        [$client, $http] = TestClient::respondingWithFixture('envelopes/messenger.send_p2p.partial_success.json');

        $result = $client->messenger->sendP2P(new SendP2PMessengerRequest(
            receptors: [new P2PMessengerReceptor('a', 'm'), new P2PMessengerReceptor('', '')],
            profile: 'p',
        ));

        self::assertSame([1000, 2014], array_map(static fn ($item) => $item->statusCode, $result->receptors));
        self::assertCount(2, json_decode((string) $http->only()->getBody(), true)['receptors']);
    }

    public function testSendTemplateKeepsLeadingZeros(): void
    {
        [$client, $http] = TestClient::respondingWithFixture('envelopes/messenger.send_template.success.json');

        $client->messenger->sendTemplate(new SendTemplateMessengerRequest(
            templateId: 'invoice_notice',
            parameters: ['invoice' => '001234', 'amount' => 2],
            receptor: '98912xxxxxxx',
            profile: 'p',
        ));

        $parameters = json_decode((string) $http->only()->getBody(), true)['parameters'];
        self::assertSame('001234', $parameters['invoice']);
        self::assertSame(2, $parameters['amount']);
    }

    public function testGetStatusBuildsTheQuery(): void
    {
        [$client, $http] = TestClient::respondingWithFixture('envelopes/messenger.get_status.success.json');

        $client->messenger->getStatus(new GetMessengerStatusRequest(messageIds: ['m1'], localIds: ['l1']));

        self::assertSame('QUERY', $http->only()->getMethod());
        self::assertSame('', $http->only()->getUri()->getQuery());
        self::assertSame(['message_ids' => ['m1'], 'local_ids' => ['l1']], json_decode((string) $http->only()->getBody(), true));
    }

    public function testUploadFilePostsMultipart(): void
    {
        [$client, $http] = TestClient::respondingWithFixture('envelopes/messenger.upload_file.success.json');

        $stream = fopen('php://memory', 'r+');
        self::assertIsResource($stream);
        fwrite($stream, 'file-contents-here');
        rewind($stream);

        $result = $client->messenger->uploadFile(new UploadMessengerFileRequest(
            stream: $stream,
            filename: 'invoice.pdf',
            contentType: 'application/pdf',
        ));

        $request = $http->only();
        self::assertSame('/v1/messenger/file', $request->getUri()->getPath());
        self::assertStringStartsWith('multipart/form-data; boundary=', $request->getHeaderLine('Content-Type'));

        $body = (string) $request->getBody();
        self::assertStringContainsString('name="file"', $body);
        self::assertStringContainsString('filename="invoice.pdf"', $body);
        self::assertStringContainsString('Content-Type: application/pdf', $body);
        self::assertStringContainsString('file-contents-here', $body);

        self::assertNotSame('', $result->fileId);
    }

    public function testTheMultipartBoundaryIsRandomPerBuilder(): void
    {
        $factory = new HttpFactory();

        // Two builders must not share a boundary, or concurrent uploads could
        // collide. This is why tests parse the boundary instead of hard-coding.
        self::assertNotSame(
            (new MultipartStreamBuilder($factory))->getContentType(),
            (new MultipartStreamBuilder($factory))->getContentType(),
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function headerInjectionProvider(): iterable
    {
        yield 'carriage return in the filename' => ["evil\r.txt"];
        yield 'newline in the filename' => ["evil\n.txt"];
        yield 'null byte in the filename' => ["evil\0.txt"];
    }

    /**
     * A filename is interpolated into a multipart header, so a control
     * character in it would let a caller inject their own headers.
     */
    #[DataProvider('headerInjectionProvider')]
    public function testControlCharactersInAFilenameAreRejected(string $filename): void
    {
        $factory = new HttpFactory();
        $builder = new MultipartStreamBuilder($factory);
        $stream = fopen('php://memory', 'r+');
        self::assertIsResource($stream);

        $this->expectException(AdsefidValidationException::class);
        $builder->buildSingleFile('file', $filename, 'text/plain', $stream);
    }

    public function testAQuoteInAFilenameIsEscapedNotRejected(): void
    {
        $factory = new HttpFactory();
        $builder = new MultipartStreamBuilder($factory);
        $stream = fopen('php://memory', 'r+');
        self::assertIsResource($stream);
        fwrite($stream, 'x');
        rewind($stream);

        $body = (string) $builder->buildSingleFile('file', 'we"ird.txt', 'text/plain', $stream);

        self::assertStringContainsString('filename="we\\"ird.txt"', $body);
    }

    /**
     * @return iterable<string, array{callable(): mixed}>
     */
    public static function invalidRequestProvider(): iterable
    {
        yield 'empty message' => [static fn () => new SendSingleMessengerRequest('', 'a', 'p')];
        yield 'empty profile' => [static fn () => new SendSingleMessengerRequest('m', 'a', '')];
        yield 'message over the limit' => [static fn () => new SendSingleMessengerRequest(str_repeat('x', 4001), 'a', 'p')];
        yield 'no receptors' => [static fn () => new SendBulkMessengerRequest([], 'm', 'p')];
        yield 'cancel with neither id list' => [static fn () => new CancelMessengerRequest()];
        yield 'status with neither id list' => [static fn () => new GetMessengerStatusRequest()];
    }

    /**
     * @param callable(): mixed $build
     */
    #[DataProvider('invalidRequestProvider')]
    public function testInvalidRequestsAreRejectedAtConstruction(callable $build): void
    {
        $this->expectException(AdsefidValidationException::class);
        $build();
    }

    public function testUploadFileRejectsContentAbove15MiB(): void
    {
        [$client, $http] = TestClient::respondingWithFixture('envelopes/messenger.upload_file.success.json');
        $stream = fopen('php://memory', 'r+');
        self::assertIsResource($stream);
        fwrite($stream, str_repeat("\0", MultipartStreamBuilder::MAX_FILE_BYTES + 1));
        rewind($stream);

        try {
            $client->messenger->uploadFile(new UploadMessengerFileRequest($stream, 'a.mp4', 'video/mp4'));
            self::fail('Expected a validation exception.');
        } catch (AdsefidValidationException) {
            self::assertSame(0, $http->count());
        }
    }

    public function testUploadFileAcceptsExactly15MiB(): void
    {
        [$client] = TestClient::respondingWithFixture('envelopes/messenger.upload_file.success.json');
        $stream = fopen('php://memory', 'r+');
        self::assertIsResource($stream);
        fwrite($stream, str_repeat("\0", MultipartStreamBuilder::MAX_FILE_BYTES));
        rewind($stream);

        $result = $client->messenger->uploadFile(new UploadMessengerFileRequest($stream, 'a.mp4', 'video/mp4'));

        self::assertNotSame('', $result->fileId);
    }
}
