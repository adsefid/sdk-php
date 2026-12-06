<?php

declare(strict_types=1);

namespace Adsefid\Sdk\Exceptions;

use Adsefid\Sdk\Enums\WebServiceResponseCode;
use Adsefid\Sdk\Models\Common\ApiErrorDetails;

/**
 * Thrown when the adsefid.com API returns a `status: "error"` envelope or a
 * non-2xx response without one. A malformed 2xx body is an
 * `AdsefidTransportException` instead.
 */
class AdsefidApiException extends AdsefidException
{
    /**
     * @param int                      $rawCode       The raw `error.code` from the response, or `-1` when a non-2xx response carried no error envelope (`2036` for a bare HTTP 429).
     * @param ?WebServiceResponseCode  $responseCode  `$rawCode` mapped to the enum, or `null` if this SDK version doesn't recognize the code yet — always trust `$rawCode` over this.
     * @param string                   $name          The server's `error.name` (e.g. `INVALID_LINE`), or a synthetic name (`UNKNOWN_ERROR`, or `RATE_LIMITED` for a bare HTTP 429) when no envelope was decoded.
     * @param ?ApiErrorDetails         $details       Structured `error.details`, or `null` when absent.
     */
    public function __construct(
        string $message,
        public readonly int $rawCode,
        public readonly ?WebServiceResponseCode $responseCode,
        public readonly string $name,
        public readonly int $httpStatusCode,
        public readonly ?ApiErrorDetails $details,
    ) {
        parent::__construct($message);
    }
}
