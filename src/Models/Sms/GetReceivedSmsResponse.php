<?php

declare(strict_types=1);

namespace Adsefid\Sdk\Models\Sms;

use Adsefid\Sdk\Support\Wire;

final class GetReceivedSmsResponse
{
    /**
     * @param list<ReceivedSmsMessage> $messages
     */
    public function __construct(
        public readonly array $messages,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            messages: array_map(
                static fn (array $message): ReceivedSmsMessage => ReceivedSmsMessage::fromArray($message),
                Wire::objects($data, 'messages'),
            ),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'messages' => array_map(static fn (ReceivedSmsMessage $message): array => $message->toArray(), $this->messages),
        ];
    }
}
