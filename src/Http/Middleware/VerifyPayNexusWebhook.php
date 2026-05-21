<?php

namespace PayNexus\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use PayNexus\PayNexusClient;
use Symfony\Component\HttpFoundation\Response;

class VerifyPayNexusWebhook
{
    public function handle(Request $request, Closure $next): Response
    {
        $secret = config('paynexus.webhook.secret');

        if (!$secret) {
            return $next($request);
        }

        $signature = $request->header('X-PayNexus-Signature', '');
        $client = app(PayNexusClient::class);

        if (!$client->verifyWebhookSignature($request->getContent(), $signature)) {
            abort(403, 'Invalid webhook signature');
        }

        return $next($request);
    }
}
