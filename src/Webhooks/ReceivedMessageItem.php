<?php

declare(strict_types=1);

namespace Adsefid\Sdk\Webhooks;

use Adsefid\Sdk\Support\Wire;

/**
 * One inbound SMS carried by a `ReceiveWebhookEvent`.
 */
final readonly class ReceivedMessageItem
{
    public function __construct(
        public int $id,
        public string $lineNumber,
        public string $sender,
        public string $message,
        public \DateTimeImmutable $receiveDate,
    ) {
    }

    /**
     * @param array<string, mixed> $item
     */
    public static function fromArray(array $item): self
    {
        return new self(
            id: Wire::int($item, 'id'),
            lineNumber: Wire::string($item, 'line_number'),
            sender: Wire::string($item, 'sender'),
            message: Wire::string($item, 'message'),
            receiveDate: Wire::date($item, 'receive_date'),
        );
    }
}
