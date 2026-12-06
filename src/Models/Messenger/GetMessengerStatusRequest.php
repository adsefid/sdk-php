<?php

declare(strict_types=1);

namespace Adsefid\Sdk\Models\Messenger;

use Adsefid\Sdk\Exceptions\AdsefidValidationException;
use Adsefid\Sdk\Support\Validator;

final class GetMessengerStatusRequest
{
    private const MAX_COMBINED_IDS = 2000;

    /** @var list<string> */
    private readonly array $uniqueMessageIds;

    /** @var list<string> */
    private readonly array $uniqueLocalIds;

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
        Validator::requireAtLeastOne([$this->messageIds, $this->localIds], ['message_ids', 'local_ids']);
        $this->uniqueMessageIds = array_values(array_unique($this->messageIds));
        $this->uniqueLocalIds = array_values(array_unique($this->localIds));
        Validator::maxCount(count($this->uniqueMessageIds) + count($this->uniqueLocalIds), self::MAX_COMBINED_IDS, 'message_ids+local_ids');
    }

    /**
     * @return array<string, list<string>|null>
     */
    public function toQuery(): array
    {
        return [
            'message_ids' => $this->messageIds === [] ? null : $this->uniqueMessageIds,
            'local_ids' => $this->localIds === [] ? null : $this->uniqueLocalIds,
        ];
    }

    /** @return array<string, list<string>> */
    public function toArray(): array
    {
        return array_filter($this->toQuery(), static fn (?array $ids): bool => $ids !== null);
    }
}
