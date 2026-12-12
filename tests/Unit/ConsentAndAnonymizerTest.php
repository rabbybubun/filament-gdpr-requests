<?php

namespace Rabbybubun\FilamentGdprRequests\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Rabbybubun\FilamentGdprRequests\Support\Anonymizer;
use Rabbybubun\FilamentGdprRequests\Support\ConsentState;

class ConsentAndAnonymizerTest extends TestCase
{
    public function test_consent_status_rules(): void
    {
        $this->assertTrue(ConsentState::isValidStatus('granted'));
        $this->assertFalse(ConsentState::isValidStatus('maybe'));
        $this->assertTrue(ConsentState::canWithdraw('granted'));
        $this->assertTrue(ConsentState::canGrant('withdrawn'));
    }

    public function test_proof_normalization_hashes_wording(): void
    {
        $proof = ConsentState::normalizeProof([
            'source' => 'checkout',
            'wording' => 'I agree',
            'campaign' => 'ramadan',
        ]);

        $this->assertSame('checkout', $proof['source']);
        $this->assertSame(hash('sha256', 'I agree'), $proof['wording_hash']);
        $this->assertSame('ramadan', $proof['extra']['campaign']);
    }

    public function test_anonymized_email_is_deterministic_and_hidden(): void
    {
        $this->assertStringEndsWith('@example.invalid', Anonymizer::email('a@b.com'));
        $this->assertSame(Anonymizer::email('a@b.com'), Anonymizer::email('A@b.com'));
        $this->assertStringNotContainsString('secret', Anonymizer::email('secret@b.com'));
    }

    public function test_scrub_keeps_statistics(): void
    {
        $scrubbed = Anonymizer::scrub([
            'email' => 'x@y.com', 'name' => 'Real', 'phone' => '01',
            'ip_address' => '203.0.113.9', 'total_spent' => 5000,
        ]);

        $this->assertSame('Anonymized user', $scrubbed['name']);
        $this->assertNull($scrubbed['phone']);
        $this->assertSame('203.0.113.0', $scrubbed['ip_address']);
        $this->assertSame(5000, $scrubbed['total_spent']);
    }
}
