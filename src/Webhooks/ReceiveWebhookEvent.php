<?php

declare(strict_types=1);

namespace Adsefid\Sdk\Webhooks;

use Adsefid\Sdk\Support\Wire;

final readonly class ReceiveWebhookEvent extends WebhookEvent
{
    /**
     * @param list<ReceivedMessageItem> $data
     */
    public function __construct(
        string $id,
        string $type,
        \DateTimeImmutable $occurredAt,
        int $attempt,
        string $version,
        public array $data,
    ) {
        parent::__construct($id, $type, $occurredAt, $attempt, $version);
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function fromArray(array $payload): self
    {
        return new self(
            id: Wire::string($payload, 'id'),
            type: Wire::string($payload, 'type'),
            occurredAt: Wire::date($payload, 'occurred_at'),
            attempt: Wire::int($payload, 'attempt'),
            version: Wire::string($payload, 'version'),
            data: array_map(
                static fn (array $item): ReceivedMessageItem => ReceivedMessageItem::fromArray($item),
                Wire::objects($payload, 'data'),
            ),
        );
    }
}
