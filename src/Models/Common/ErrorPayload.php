<?php

declare(strict_types=1);

namespace Adsefid\Sdk\Models\Common;

use Adsefid\Sdk\Exceptions\AdsefidTransportException;
use Adsefid\Sdk\Support\Wire;

/**
 * Maps the `error` object of the standard error envelope:
 * `{"status":"error","error":{"code":..,"name":..,"details":..}}`.
 */
final class ErrorPayload
{
    public function __construct(
        public readonly int $code,
        public readonly string $name,
        public readonly ?ApiErrorDetails $details,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     *
     * @throws AdsefidTransportException if `code` is not an integer or `name` is not a string.
     */
    public static function fromArray(array $data): self
    {
        $details = null;

        if (is_array($data['details'] ?? null)) {
            try {
                $details = ApiErrorDetails::fromArray($data['details']);
            } catch (AdsefidTransportException) {
                $details = null;
            }
        }

        return new self(
            code: Wire::int($data, 'code'),
            name: Wire::string($data, 'name'),
            details: $details,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $data = [
            'code' => $this->code,
            'name' => $this->name,
        ];

        if ($this->details !== null) {
            $data['details'] = $this->details->toArray();
        }

        return $data;
    }
}
