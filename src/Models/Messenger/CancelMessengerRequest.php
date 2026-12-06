<?php

declare(strict_types=1);

namespace Adsefid\Sdk\Models\Messenger;

use Adsefid\Sdk\Exceptions\AdsefidValidationException;
use Adsefid\Sdk\Support\Validator;

final class CancelMessengerRequest
{
    private const MAX_COMBINED_IDS = 2000;

    /**
     * @param string[] $messageIds
     * @param string[] $localIds
     *
     * @throws AdsefidValidationException if id lists are empty or exceed 2000 distinct ids combined.
     */
    public function __construct(
        public readonly array $messageIds = [],
        public readonly array $localIds = [],
    ) {
        Validator::idLookup($this->messageIds, $this->localIds, self::MAX_COMBINED_IDS);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'message_ids' => array_values($this->messageIds),
            'local_ids' => array_values($this->localIds),
        ];
    }
}
