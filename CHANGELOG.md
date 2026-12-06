# Changelog

## Unreleased

### Breaking
- `Support\LocalIdValidator` is renamed `Support\Validator`; `Transport`, `MultipartStreamBuilder`,
  `Validator`, `TemplateParameters` and `Wire` are `@internal`.
- Unknown values are preserved: response `lineSelector` is `LineSelector|int|null`,
  `UserLine::$lineSelector` is `LineSelector|int`, template `state` is `TemplateState|string`, and an
  unrecognized template parameter type is kept as a string in `UserTemplateItem::$parameters`.
- `UserInfo::$companyName`, `$email` and `$phone` are `?string`.
- A non-2xx response without an error envelope throws `AdsefidApiException` with `rawCode` `-1` and
  name `UNKNOWN_ERROR` (was the HTTP status and `HTTP_ERROR`); a bare 429 has `rawCode` `2036` and name
  `RATE_LIMITED`. Any 429 is an `AdsefidRateLimitException`.

### Fixed
- Response decoding is strict: a number sent where a string is expected (or the reverse), a numeric string
  where a number is expected, or a missing list, map, count or `parameters` field throws `AdsefidTransportException` instead of being coerced or defaulted; nullable fields may still be absent or null. Datetimes must
  match `YYYY-MM-DDThh:mm:ss[.f{1,7}](Z|+hh:mm)` and be real dates; webhook models follow the same rules.
- An error envelope whose `error` object is malformed is no longer turned into an invented API error: a
  non-2xx is `rawCode` `-1` / `UNKNOWN_ERROR` and a 2xx is a transport error.
- `ClientConfig` rejects an API key containing CR or LF, and a base URL with a query string or fragment.
- Cancel, bulk and P2P request bodies always send JSON lists, even when the input array has gaps in its keys.
- A request string that is not valid UTF-8 throws `AdsefidValidationException` instead of a raw `JsonException`.
- Status and cancel lookups share one validation helper that deduplicates the IDs once.
- An empty template `parameters` map is sent as `{}` (was `[]`, which the service rejects), so
  templates without parameters can be sent.
- Status lookups send ids joined by literal commas, and a GET whose path and query pass 8,000
  characters throws `AdsefidValidationException` instead of reaching the gateway's HTML 414.
- `WebhookVerifier::fromKey('')` and `new WebhookVerifier('')` are rejected, and signatures are compared
  as decoded digest bytes.
- A response with a missing or mistyped field, or an invalid datetime, throws
  `AdsefidTransportException` instead of raising a PHP warning or `ValueError`.
- A 2xx whose `data` is not an array is a malformed response.

### Added
- Request bodies use `JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES` (about 2x smaller for Persian text).
- `MultipartStreamBuilder::MAX_FILE_BYTES`; uploads above 15 MiB are rejected before sending.
- CI runs PHP 8.2 (highest and lowest dependencies), 8.5 and 8.6 (highest dependencies). The `build`
  check now fails when any test leg fails, and `shivammathur/setup-php` is pinned to 2.40.0.
- `ext-mbstring` and `ext-ctype` are declared in `composer.json`; the code already needs them.
- Deterministic fixture-mutation tests for every response and webhook shape, and a boundary test for the
  8,000-character GET limit.
