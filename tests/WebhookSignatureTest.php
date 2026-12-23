<?php

namespace PayNexus\Tests;

use PayNexus\Support\WebhookSignature;
use PHPUnit\Framework\TestCase;

class WebhookSignatureTest extends TestCase
{
    private string $body = '{"event":"payment.completed","data":{"country":"UG"}}';

    public function test_plain_and_prefixed_v1_signatures(): void
    {
        $sig = hash_hmac('sha256', $this->body, 'whsec_x');
        $this->assertTrue(WebhookSignature::verify($this->body, $sig, 'whsec_x'));
        $this->assertTrue(WebhookSignature::verify($this->body, 'sha256=' . $sig, 'whsec_x'));
        $this->assertFalse(WebhookSignature::verify($this->body, 'bad', 'whsec_x'));
        $this->assertFalse(WebhookSignature::verify($this->body, $sig, ''));
    }

    public function test_v2_signature_is_bound_to_the_timestamp(): void
    {
        $ts = (string) time();
        $v2 = 't=' . $ts . ',v1=' . hash_hmac('sha256', $ts . '.' . $this->body, 'whsec_x');

        $this->assertTrue(WebhookSignature::verify($this->body, '', 'whsec_x', $v2, $ts));
        $this->assertFalse(WebhookSignature::verify($this->body, '', 'whsec_x', $v2, (string) ($ts + 60)));
        $this->assertFalse(WebhookSignature::verify($this->body . ' ', '', 'whsec_x', $v2, $ts));
    }
}
