<?php

declare(strict_types=1);

namespace Adsefid\Sdk\Support;

use Adsefid\Sdk\Enums\LineSelector;
use Adsefid\Sdk\Enums\TemplateState;
use Adsefid\Sdk\Exceptions\AdsefidTransportException;
use Adsefid\Sdk\Models\Common\ApiFieldError;

/**
 * Typed reads from a decoded response body. A missing key or a value of the wrong type is a
 * malformed response, reported as {@see AdsefidTransportException} instead of a PHP warning or
 * a silently coerced default.
 *
 * @internal
 */
final class Wire
{
    private const DATETIME_PATTERN = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d{1,7})?(Z|[+-]\d{2}:\d{2})$/D';

    private function __construct()
    {
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function string(array $data, string $key): string
    {
        $value = self::required($data, $key);

        if (is_string($value)) {
            return $value;
        }

        throw self::malformed($key, 'a string');
    }

    /**
     * An absent key and an explicit null both give null; any other value must be a string.
     *
     * @param array<array-key, mixed> $data
     */
    public static function nullableString(array $data, string $key): ?string
    {
        if (($data[$key] ?? null) === null) {
            return null;
        }

        return self::string($data, $key);
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function int(array $data, string $key): int
    {
        $value = self::required($data, $key);

        if (is_int($value)) {
            return $value;
        }

        throw self::malformed($key, 'an integer');
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function float(array $data, string $key): float
    {
        $value = self::required($data, $key);

        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        throw self::malformed($key, 'a number');
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function bool(array $data, string $key): bool
    {
        $value = self::required($data, $key);

        if (is_bool($value)) {
            return $value;
        }

        throw self::malformed($key, 'a boolean');
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function date(array $data, string $key): \DateTimeImmutable
    {
        $value = self::required($data, $key);

        return self::parseDate($value, $key);
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function nullableDate(array $data, string $key): ?\DateTimeImmutable
    {
        $value = $data[$key] ?? null;

        return $value === null ? null : self::parseDate($value, $key);
    }

    /**
     * @param array<array-key, mixed> $data
     *
     * @return array<array-key, mixed>
     */
    public static function array(array $data, string $key): array
    {
        $value = self::required($data, $key);

        if (!is_array($value)) {
            throw self::malformed($key, 'an array');
        }

        return $value;
    }

    /**
     * A JSON array of objects: a list whose every entry is itself an object.
     *
     * @param array<array-key, mixed> $data
     *
     * @return list<array<array-key, mixed>>
     */
    public static function list(array $data, string $key): array
    {
        $value = self::array($data, $key);

        if (!array_is_list($value)) {
            throw self::malformed($key, 'an array');
        }

        foreach ($value as $item) {
            if (!is_array($item)) {
                throw self::malformed($key, 'an array of objects');
            }
        }

        return $value;
    }

    /**
     * A JSON object of field names mapped to field errors.
     *
     * @param array<array-key, mixed> $data
     *
     * @return array<string, ApiFieldError>
     */
    public static function fieldErrors(array $data, string $key): array
    {
        $raw = self::array($data, $key);
        $errors = [];

        foreach (array_keys($raw) as $field) {
            $errors[(string) $field] = ApiFieldError::fromArray(self::array($raw, (string) $field));
        }

        return $errors;
    }

    /**
     * A JSON object of integer status codes mapped to integer counts.
     *
     * @param array<array-key, mixed> $data
     *
     * @return array<int, int>
     */
    public static function counts(array $data, string $key): array
    {
        $counts = [];

        foreach (self::array($data, $key) as $code => $count) {
            if (!is_int($code) || !is_int($count)) {
                throw self::malformed($key, 'an object of integer counts keyed by integer status code');
            }

            $counts[$code] = $count;
        }

        return $counts;
    }

    /**
     * A JSON object of template parameter values (string, integer or float).
     *
     * @param array<array-key, mixed> $data
     *
     * @return array<string, string|int|float>
     */
    public static function templateParameters(array $data, string $key): array
    {
        $parameters = [];

        foreach (self::array($data, $key) as $name => $value) {
            if (!is_string($value) && !is_int($value) && !is_float($value)) {
                throw self::malformed($key, 'an object of string or number values');
            }

            $parameters[(string) $name] = $value;
        }

        return $parameters;
    }

    /**
     * A known line selector, or the raw number for one this SDK does not know yet.
     *
     * @param array<array-key, mixed> $data
     */
    public static function lineSelector(array $data, string $key): LineSelector|int|null
    {
        if (($data[$key] ?? null) === null) {
            return null;
        }

        return self::requiredLineSelector($data, $key);
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function requiredLineSelector(array $data, string $key): LineSelector|int
    {
        $raw = self::int($data, $key);

        return LineSelector::tryFrom($raw) ?? $raw;
    }

    /**
     * A known template state, or the raw string for one this SDK does not know yet.
     *
     * @param array<array-key, mixed> $data
     */
    public static function templateState(array $data, string $key): TemplateState|string
    {
        $raw = self::string($data, $key);

        return TemplateState::tryFrom($raw) ?? $raw;
    }

    /**
     * The wire value of an enum member or of the raw value that stood in for an unknown one.
     */
    public static function value(\BackedEnum|int|string|null $value): int|string|null
    {
        return $value instanceof \BackedEnum ? $value->value : $value;
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private static function required(array $data, string $key): mixed
    {
        if (!array_key_exists($key, $data) || $data[$key] === null) {
            throw new AdsefidTransportException(sprintf('The API response is missing "%s".', $key));
        }

        return $data[$key];
    }

    private static function parseDate(mixed $value, string $key): \DateTimeImmutable
    {
        if (!is_string($value)) {
            throw self::malformed($key, 'an ISO-8601 datetime string');
        }

        if (preg_match(self::DATETIME_PATTERN, $value) !== 1) {
            throw new AdsefidTransportException(sprintf('The API response has an invalid datetime in "%s".', $key));
        }

        try {
            $date = new \DateTimeImmutable($value);
        } catch (\Exception $exception) {
            throw new AdsefidTransportException(sprintf('The API response has an invalid datetime in "%s".', $key), $exception);
        }

        $problems = \DateTimeImmutable::getLastErrors();
        if ($problems !== false && ($problems['warning_count'] > 0 || $problems['error_count'] > 0)) {
            throw new AdsefidTransportException(sprintf('The API response has an invalid datetime in "%s".', $key));
        }

        return $date;
    }

    private static function malformed(string $key, string $expected): AdsefidTransportException
    {
        return new AdsefidTransportException(sprintf('The API response field "%s" must be %s.', $key, $expected));
    }
}
