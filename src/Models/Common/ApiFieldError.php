<?php

declare(strict_types=1);

namespace Adsefid\Sdk\Models\Common;

use Adsefid\Sdk\Enums\WebServiceResponseCode;
use Adsefid\Sdk\Support\Wire;

/** One field-level API error in an error envelope. */
final class ApiFieldError
{
    public function __construct(
        public readonly int $rawCode,
        public readonly ?WebServiceResponseCode $responseCode,
        public readonly string $name,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $rawCode = Wire::int($data, 'code');

        return new self(
            rawCode: $rawCode,
            responseCode: WebServiceResponseCode::tryFrom($rawCode),
            name: Wire::string($data, 'name'),
        );
    }

    /** @return array{code: int, name: string} */
    public function toArray(): array
    {
        return ['code' => $this->rawCode, 'name' => $this->name];
    }
}
