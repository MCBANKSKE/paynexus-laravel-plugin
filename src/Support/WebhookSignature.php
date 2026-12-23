<?php

namespace PayNexus\Support;

/**
 * PayNexus webhook signatures.
 *
 * X-PayNexus-Signature     hex HMAC-SHA256(rawBody, secret); older servers
 *                          prefix it with "sha256=", which is accepted.
 * X-PayNexus-Signature-V2  "t=<timestamp>,v1=<hex HMAC-SHA256(timestamp . '.' . rawBody)>"
 *                          (PaynexusSystem). Checked first when present, because
 *                          it ties the signature to the timestamp.
 */
final class WebhookSignature
{
    public static function verify(string $payload, string $signature, ?string $secret, ?string $signatureV2 = null, ?string $timestamp = null): bool
    {
        if (empty($secret)) {
            return false;
        }

        if ($signatureV2) {
            parse_str(str_replace(',', '&', $signatureV2), $parts);
            $t = (string) ($parts['t'] ?? '');
            $v1 = (string) ($parts['v1'] ?? '');
            if ($t === '' || $v1 === '' || ($timestamp !== null && $t !== (string) $timestamp)) {
                return false;
            }

            return hash_equals(hash_hmac('sha256', $t . '.' . $payload, $secret), $v1);
        }

        if (str_starts_with($signature, 'sha256=')) {
            $signature = substr($signature, 7);
        }

        return $signature !== '' && hash_equals(hash_hmac('sha256', $payload, $secret), $signature);
    }
}
