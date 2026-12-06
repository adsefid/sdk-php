<?php

declare(strict_types=1);

namespace Adsefid\Sdk\Models\Common;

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
     */
    public static function fromArray(array $data): self
    {
        return new self(
            code: Wire::int($data, 'code'),
            name: Wire::string($data, 'name'),
            details: ($data['details'] ?? null) === null
                ? null
                : ApiErrorDetails::fromArray(Wire::array($data, 'details')),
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
