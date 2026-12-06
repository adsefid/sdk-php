<?php

declare(strict_types=1);

namespace Adsefid\Sdk\Models\Sms;

use Adsefid\Sdk\Exceptions\AdsefidValidationException;
use Adsefid\Sdk\Support\Validator;

final class GetReceivedSmsRequest
{
    private const MIN_COUNT = 1;
    private const MAX_COUNT = 499;
    private const SINCE_FORMAT = 'Y-m-d\TH:i:s.uP';

    /**
     * @throws AdsefidValidationException if `lineNumber` is empty or `count` is outside `1`-`499`.
     */
    public function __construct(
        public readonly string $lineNumber,
        public readonly ?int $count = null,
        public readonly ?\DateTimeImmutable $since = null,
    ) {
        Validator::requireNonEmpty($this->lineNumber, 'line_number');

        if ($this->count !== null) {
            Validator::intRange($this->count, self::MIN_COUNT, self::MAX_COUNT, 'count');
        }
    }

    /**
     * @return array<string, string|null>
     */
    public function toQuery(): array
    {
        return [
            'line_number' => $this->lineNumber,
            'count' => $this->count !== null ? (string) $this->count : null,
            'since' => $this->since?->format(self::SINCE_FORMAT),
        ];
    }
}
