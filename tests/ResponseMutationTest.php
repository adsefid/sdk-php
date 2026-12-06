<?php

declare(strict_types=1);

namespace Adsefid\Sdk\Tests;

use Adsefid\Sdk\AdsefidClient;
use Adsefid\Sdk\Exceptions\AdsefidException;
use Adsefid\Sdk\Exceptions\AdsefidTransportException;
use Adsefid\Sdk\Models\Messenger\BulkMessengerReceptor;
use Adsefid\Sdk\Models\Messenger\CancelMessengerRequest;
use Adsefid\Sdk\Models\Messenger\GetMessengerStatusRequest;
use Adsefid\Sdk\Models\Messenger\P2PMessengerReceptor;
use Adsefid\Sdk\Models\Messenger\SendBulkMessengerRequest;
use Adsefid\Sdk\Models\Messenger\SendP2PMessengerRequest;
use Adsefid\Sdk\Models\Messenger\SendSingleMessengerRequest;
use Adsefid\Sdk\Models\Messenger\SendTemplateMessengerRequest;
use Adsefid\Sdk\Models\Messenger\UploadMessengerFileRequest;
use Adsefid\Sdk\Models\Sms\BulkSmsReceptor;
use Adsefid\Sdk\Models\Sms\CancelSmsRequest;
use Adsefid\Sdk\Models\Sms\GetReceivedSmsRequest;
use Adsefid\Sdk\Models\Sms\GetSmsStatusRequest;
use Adsefid\Sdk\Models\Sms\P2PSmsMessage;
use Adsefid\Sdk\Models\Sms\SendBulkSmsRequest;
use Adsefid\Sdk\Models\Sms\SendP2PSmsRequest;
use Adsefid\Sdk\Models\Sms\SendSingleSmsRequest;
use Adsefid\Sdk\Models\Sms\SendTemplateSmsRequest;
use Adsefid\Sdk\Models\User\GetUserTemplatesRequest;
use Adsefid\Sdk\Tests\Support\Fixtures;
use Adsefid\Sdk\Tests\Support\TestClient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Walks every golden success fixture and mutates it deterministically: any variant either decodes
 * or raises an SDK exception, never a raw PHP error, and a wrongly typed or junk-datetime field
 * always raises.
 */
final class ResponseMutationTest extends TestCase
{
    private const DATETIME_KEY = '/(_time|_date|_at)$/';

    private const JUNK_DATETIMES = ['now', '1', '2026-02-31T10:00:00Z', '2026-04-04 10:00:00', '2026-04-04T10:00:00', '2026-04-04T10:00:00.12345678Z', "2026-04-04T10:00:00Z\n"];

    /**
     * @return iterable<string, array{string, \Closure(AdsefidClient): mixed}>
     */
    public static function endpointProvider(): iterable
    {
        yield 'sms single' => ['envelopes/sms.send_single.success.json', static fn (AdsefidClient $c) => $c->sms->sendSingle(new SendSingleSmsRequest('9891', '3000', 'm'))];
        yield 'sms bulk' => ['envelopes/sms.send_bulk.partial_success.json', static fn (AdsefidClient $c) => $c->sms->sendBulk(new SendBulkSmsRequest([new BulkSmsReceptor('a')], 'm', '3000'))];
        yield 'sms p2p' => ['envelopes/sms.send_p2p.partial_success.json', static fn (AdsefidClient $c) => $c->sms->sendP2P(new SendP2PSmsRequest([new P2PSmsMessage('a', 'x')], '3000'))];
        yield 'sms template' => ['envelopes/sms.send_template.success.json', static fn (AdsefidClient $c) => $c->sms->sendTemplate(new SendTemplateSmsRequest('t', [], '9891', '3000'))];
        yield 'sms status' => ['envelopes/sms.get_status.success.json', static fn (AdsefidClient $c) => $c->sms->getStatus(new GetSmsStatusRequest(['m1']))];
        yield 'sms cancel' => ['envelopes/sms.cancel.success.json', static fn (AdsefidClient $c) => $c->sms->cancel(new CancelSmsRequest(['m1']))];
        yield 'sms cancel partial' => ['envelopes/cancel.partial_success.json', static fn (AdsefidClient $c) => $c->sms->cancel(new CancelSmsRequest(['m1']))];
        yield 'sms received' => ['envelopes/sms.get_received.success.json', static fn (AdsefidClient $c) => $c->sms->getReceived(new GetReceivedSmsRequest('3000'))];
        yield 'messenger single' => ['envelopes/messenger.send_single.success.json', static fn (AdsefidClient $c) => $c->messenger->sendSingle(new SendSingleMessengerRequest('m', '9891', 'p'))];
        yield 'messenger bulk' => ['envelopes/messenger.send_bulk.partial_success.json', static fn (AdsefidClient $c) => $c->messenger->sendBulk(new SendBulkMessengerRequest([new BulkMessengerReceptor('a')], 'm', 'p'))];
        yield 'messenger p2p' => ['envelopes/messenger.send_p2p.partial_success.json', static fn (AdsefidClient $c) => $c->messenger->sendP2P(new SendP2PMessengerRequest([new P2PMessengerReceptor('a', 'm')], 'p'))];
        yield 'messenger template' => ['envelopes/messenger.send_template.success.json', static fn (AdsefidClient $c) => $c->messenger->sendTemplate(new SendTemplateMessengerRequest('t', [], '9891', 'p'))];
        yield 'messenger status' => ['envelopes/messenger.get_status.success.json', static fn (AdsefidClient $c) => $c->messenger->getStatus(new GetMessengerStatusRequest(['m1']))];
        yield 'messenger cancel' => ['envelopes/messenger.cancel.success.json', static fn (AdsefidClient $c) => $c->messenger->cancel(new CancelMessengerRequest(['m1']))];
        yield 'messenger upload' => ['envelopes/messenger.upload_file.success.json', static function (AdsefidClient $c) {
            $stream = fopen('php://memory', 'r+');
            self::assertIsResource($stream);
            fwrite($stream, 'x');
            rewind($stream);

            return $c->messenger->uploadFile(new UploadMessengerFileRequest($stream, 'a.txt', 'text/plain'));
        }];
        yield 'user info' => ['envelopes/user.get_info.success.json', static fn (AdsefidClient $c) => $c->user->getInfo()];
        yield 'user lines' => ['envelopes/user.get_lines.success.json', static fn (AdsefidClient $c) => $c->user->getLines()];
        yield 'user profiles' => ['envelopes/user.get_profiles.success.json', static fn (AdsefidClient $c) => $c->user->getProfiles()];
        yield 'user templates' => ['envelopes/user.get_templates.success.json', static fn (AdsefidClient $c) => $c->user->getTemplates(new GetUserTemplatesRequest())];
    }

    /**
     * @param \Closure(AdsefidClient): mixed $call
     */
    #[DataProvider('endpointProvider')]
    public function testMutatedBodiesDecodeOrRaiseASdkException(string $fixture, \Closure $call): void
    {
        $envelope = Fixtures::json($fixture);
        $original = $envelope['data'];
        self::assertSame('decoded', self::attempt($call, $original), 'the unmodified fixture must decode');

        $raised = 0;
        foreach (self::paths($original) as $path) {
            $leaf = self::get($original, $path);
            $key = (string) end($path);

            $variants = ['delete' => null, 'null' => null, 'string' => 'x', 'number' => 12345, 'bool' => true, 'list' => [], 'object' => new \stdClass()];
            foreach ($variants as $name => $value) {
                $mutated = $name === 'delete' ? self::delete($original, $path) : self::set($original, $path, $value);
                $outcome = self::attempt($call, $mutated);
                $raised += $outcome === 'raised' ? 1 : 0;

                if ($name === 'delete' && $leaf === null) {
                    self::assertSame('decoded', $outcome, sprintf('%s: deleting nullable %s must decode', $fixture, implode('.', $path)));
                }

                if (in_array('parameters', $path, true)) {
                    continue;
                }

                $wrongKind = match (true) {
                    is_string($leaf) => $name === 'number' || $name === 'bool' || $name === 'list' || $name === 'object',
                    is_int($leaf), is_float($leaf) => $name === 'string' || $name === 'bool' || $name === 'list' || $name === 'object',
                    is_bool($leaf) => $name === 'string' || $name === 'number' || $name === 'list' || $name === 'object',
                    default => false,
                };
                if ($wrongKind) {
                    self::assertSame('raised', $outcome, sprintf('%s: %s -> %s must raise', $fixture, implode('.', $path), $name));
                }
            }

            if (is_string($leaf) && preg_match(self::DATETIME_KEY, $key) === 1) {
                foreach (self::JUNK_DATETIMES as $junk) {
                    self::assertSame('raised', self::attempt($call, self::set($original, $path, $junk)), sprintf('%s: %s = %s must raise', $fixture, implode('.', $path), json_encode($junk)));
                }
            }
        }

        self::assertGreaterThan(0, $raised);

        $whole = (string) json_encode($envelope);
        foreach ([1, intdiv(strlen($whole), 2), strlen($whole) - 1] as $length) {
            [$client] = TestClient::respondingWith(substr($whole, 0, $length));
            try {
                $call($client);
                self::fail('A truncated body must not decode.');
            } catch (AdsefidException) {
                self::addToAssertionCount(1);
            }
        }
    }

    /**
     * @param \Closure(AdsefidClient): mixed $call
     */
    private static function attempt(\Closure $call, mixed $data): string
    {
        [$client] = TestClient::respondingWith((string) json_encode(['status' => 'success', 'data' => $data]));

        try {
            $call($client);

            return 'decoded';
        } catch (AdsefidTransportException) {
            return 'raised';
        }
    }

    /**
     * @param list<int|string> $prefix
     *
     * @return list<list<int|string>>
     */
    private static function paths(mixed $node, array $prefix = []): array
    {
        $paths = [];
        if (!is_array($node)) {
            return $paths;
        }

        foreach ($node as $key => $child) {
            $path = [...$prefix, $key];
            $paths[] = $path;
            foreach (self::paths($child, $path) as $nested) {
                $paths[] = $nested;
            }
        }

        return $paths;
    }

    /**
     * @param list<int|string> $path
     */
    private static function get(mixed $node, array $path): mixed
    {
        foreach ($path as $key) {
            $node = $node[$key];
        }

        return $node;
    }

    /**
     * @param list<int|string> $path
     */
    private static function set(mixed $node, array $path, mixed $value): mixed
    {
        if ($path === []) {
            return $value;
        }

        $key = array_shift($path);
        $node[$key] = self::set($node[$key], $path, $value);

        return $node;
    }

    /**
     * @param list<int|string> $path
     */
    private static function delete(mixed $node, array $path): mixed
    {
        $key = array_shift($path);
        if ($path === []) {
            if (array_is_list($node)) {
                array_splice($node, (int) $key, 1);
            } else {
                unset($node[$key]);
            }

            return $node;
        }

        $node[$key] = self::delete($node[$key], $path);

        return $node;
    }
}
