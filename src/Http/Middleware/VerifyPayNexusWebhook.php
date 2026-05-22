<?php

namespace PayNexus\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyPayNexusWebhook
{
    public function handle(Request $request, Closure $next): Response
    {
        $secret = config('paynexus.webhook.secret');

        // If no secret is configured, let the request through
        // (development convenience — production should always set a secret).
        if (empty($secret)) {
            return $next($request);
        }

        $signature = $request->header('X-PayNexus-Signature', '');

        $expected = hash_hmac('sha256', $request->getContent(), $secret);

        if (!hash_equals($expected, $signature)) {
            abort(403, 'Invalid PayNexus webhook signature.');
        }

        // Replay protection — reject payloads older than tolerance window
        $timestamp = $request->header('X-PayNexus-Timestamp');
        if ($timestamp) {
            $tolerance = (int) config('paynexus.webhook.tolerance', 300);
            if (abs(time() - (int) $timestamp) > $tolerance) {
                abort(403, 'PayNexus webhook timestamp outside tolerance window.');
            }
        }

        return $next($request);
    }
}
