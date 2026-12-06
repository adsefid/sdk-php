<?php

declare(strict_types=1);

namespace Adsefid\Sdk\Models\Messenger;

use Adsefid\Sdk\Exceptions\AdsefidValidationException;
use Adsefid\Sdk\Support\Validator;

final class SendBulkMessengerRequest
{
    private const MESSAGE_MAX_LENGTH = 4000;

    /**
     * @param array<array-key, BulkMessengerReceptor> $receptors
     *
     * @throws AdsefidValidationException if `receptors` is empty, a request-level required field is empty, or `message` exceeds 4000 characters. Item errors are returned in the partial API response.
     */
    public function __construct(
        public readonly array $receptors,
        public readonly string $message,
        public readonly string $profile,
        public readonly ?string $fileId = null,
        public readonly ?\DateTimeImmutable $sendTime = null,
    ) {
        Validator::requireNonEmptyArray($this->receptors, 'receptors');
        Validator::requireNonEmpty($this->message, 'message');
        Validator::maxLength($this->message, self::MESSAGE_MAX_LENGTH, 'message');
        Validator::requireNonEmpty($this->profile, 'profile');
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $data = [
            'receptors' => array_values(array_map(static fn (BulkMessengerReceptor $receptor): array => $receptor->toArray(), $this->receptors)),
            'message' => $this->message,
            'profile' => $this->profile,
        ];

        if ($this->fileId !== null) {
            $data['file_id'] = $this->fileId;
        }

        if ($this->sendTime !== null) {
            $data['send_time'] = $this->sendTime->format(DATE_ATOM);
        }

        return $data;
    }
}
