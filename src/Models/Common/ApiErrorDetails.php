<?php

declare(strict_types=1);

namespace Adsefid\Sdk\Models\Common;

use Adsefid\Sdk\Support\Wire;

/** Structured `error.details`, shared by all API endpoint families. */
final class ApiErrorDetails
{
    /**
     * @param ?array<string, ApiFieldError> $errors
     * @param ?list<ApiItemError>           $items
     */
    public function __construct(
        public readonly ?array $errors = null,
        public readonly ?array $items = null,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $items = null;
        if (($data['items'] ?? null) !== null) {
            $items = array_map(
                static fn (array $item): ApiItemError => ApiItemError::fromArray($item),
                Wire::list($data, 'items'),
            );
        }

        return new self(
            errors: ($data['errors'] ?? null) === null ? null : Wire::fieldErrors($data, 'errors'),
            items: $items,
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $data = [];
        if ($this->errors !== null) {
            $data['errors'] = array_map(
                static fn (ApiFieldError $error): array => $error->toArray(),
                $this->errors,
            );
        }
        if ($this->items !== null) {
            $data['items'] = array_map(
                static fn (ApiItemError $item): array => $item->toArray(),
                $this->items,
            );
        }

        return $data;
    }
}
