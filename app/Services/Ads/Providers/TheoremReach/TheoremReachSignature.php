<?php

namespace App\Services\Ads\Providers\TheoremReach;

use Illuminate\Http\Request;

/**
 * TheoremReach publisher signatures.
 *
 * Entry (offerwall docs): URL-safe Base64 HMAC-SHA1 over the complete pre-hash URL.
 * Event webhook (docs): HMAC-SHA1 of the full URL up to &hash= with the secret key.
 * Reward callback hash algorithm is NOT fully published; we verify using the same
 * URL-up-to-hash HMAC-SHA1 family as the event webhook (hex or URL-safe Base64).
 * Confirm against the publisher dashboard test vector before production enable.
 */
final class TheoremReachSignature
{
    /**
     * Append a URL-safe Base64 HMAC-SHA1 hash to an entry URL that does not yet include hash=.
     */
    public static function signEntryUrl(string $urlBeforeHash, string $secret): string
    {
        $digest = hash_hmac('sha1', $urlBeforeHash, $secret, true);

        return rtrim(strtr(base64_encode($digest), '+/', '-_'), '=');
    }

    public static function verifyEntryUrl(string $fullUrl, string $secret): bool
    {
        $parts = self::splitHash($fullUrl);

        if ($parts === null) {
            return false;
        }

        return hash_equals(self::signEntryUrl($parts['prefix'], $secret), $parts['hash']);
    }

    /**
     * Reward / event callback: HMAC-SHA1 hex of the exact URL bytes before the hash parameter.
     */
    public static function signCallbackUrl(string $urlBeforeHash, string $secret): string
    {
        return hash_hmac('sha1', $urlBeforeHash, $secret);
    }

    /**
     * The URL exactly as it was called. Not Request::fullUrl(), which re-sorts the query string and so
     * changes the signed bytes.
     */
    public static function requestUrl(Request $request): string
    {
        return $request->getSchemeAndHttpHost().$request->getRequestUri();
    }

    public static function verifyCallbackUrl(string $fullUrl, string $secret): bool
    {
        $parts = self::splitHash($fullUrl);

        if ($parts === null || $secret === '') {
            return false;
        }

        $expectedHex = self::signCallbackUrl($parts['prefix'], $secret);
        $expectedB64 = self::signEntryUrl($parts['prefix'], $secret);
        $provided = $parts['hash'];

        return hash_equals(strtolower($expectedHex), strtolower($provided))
            || hash_equals($expectedB64, $provided);
    }

    /**
     * @return array{prefix: string, hash: string}|null
     */
    public static function splitHash(string $url): ?array
    {
        // hash must be last: anything after it would be read by the app but not covered by the signature.
        if (preg_match('/^(.*)[?&]hash=([^&]*)$/D', $url, $matches) !== 1) {
            return null;
        }

        $prefix = $matches[1];
        $hash = rawurldecode($matches[2]);

        if ($prefix === '' || $hash === '') {
            return null;
        }

        return ['prefix' => $prefix, 'hash' => $hash];
    }
}
