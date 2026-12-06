<?php

declare(strict_types=1);

namespace Adsefid\Sdk\Models\Messenger;

use Adsefid\Sdk\Exceptions\AdsefidValidationException;
use Adsefid\Sdk\Support\Validator;

final class GetMessengerStatusRequest
{
    private const MAX_COMBINED_IDS = 2000;

    /** @var array{message_ids: list<string>, local_ids: list<string>} */
    private readonly array $lookup;

    /**
     * @param string[] $messageIds
     * @param string[] $localIds
     *
     * @throws AdsefidValidationException if both `messageIds` and `localIds` are empty, or their combined count exceeds 2000.
     */
    public function __construct(
        public readonly array $messageIds = [],
        public readonly array $localIds = [],
    ) {
        $this->lookup = Validator::idLookup($this->messageIds, $this->localIds, self::MAX_COMBINED_IDS);
    }

    /**
     * @return array<string, list<string>|null>
     */
    public function toQuery(): array
    {
        return [
            'message_ids' => $this->lookup['message_ids'] === [] ? null : $this->lookup['message_ids'],
            'local_ids' => $this->lookup['local_ids'] === [] ? null : $this->lookup['local_ids'],
        ];
    }

    /** @return array<string, list<string>> */
    public function toArray(): array
    {
        return array_filter($this->toQuery(), static fn (?array $ids): bool => $ids !== null);
    }
}
