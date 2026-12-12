<?php

namespace Rabbybubun\FilamentGdprRequests\Tests\Unit;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Rabbybubun\FilamentGdprRequests\Support\SlaReminderPolicy;
use Rabbybubun\FilamentGdprRequests\Support\TenantContext;
use Rabbybubun\FilamentGdprRequests\Support\ZipArchiveBuilder;

class SlaZipTenantTest extends TestCase
{
    public function test_sla_levels(): void
    {
        $now = new DateTimeImmutable('2026-01-15 09:00:00');

        $this->assertSame('overdue', SlaReminderPolicy::levelFor($now->modify('-1 day'), $now));
        $this->assertSame('due_1d', SlaReminderPolicy::levelFor($now->modify('+12 hours'), $now));
        $this->assertSame('due_7d', SlaReminderPolicy::levelFor($now->modify('+6 days'), $now));
        $this->assertNull(SlaReminderPolicy::levelFor($now->modify('+20 days'), $now));
    }

    public function test_sla_reminder_dedup_and_escalation(): void
    {
        $now = new DateTimeImmutable('2026-01-15 09:00:00');

        $this->assertTrue(SlaReminderPolicy::shouldRemind('due_7d', null, $now));
        $this->assertFalse(SlaReminderPolicy::shouldRemind(
            'due_7d', ['level' => 'due_7d', 'at' => $now->format(DATE_ATOM)], $now
        ));
        $this->assertTrue(SlaReminderPolicy::shouldRemind(
            'overdue', ['level' => 'overdue', 'at' => $now->modify('-2 days')->format(DATE_ATOM)], $now, 1
        ));
    }

    public function test_zip_builder_produces_valid_archive(): void
    {
        $bytes = ZipArchiveBuilder::build([
            'manifest.json' => '{"a":1}',
            'sections/profile.json' => '{"name":"x"}',
            '../evil.txt' => 'nope',
        ]);

        $this->assertStringStartsWith("PK\x03\x04", $bytes);
        $this->assertStringContainsString('sections/profile.json', $bytes);
        $this->assertStringNotContainsString('../evil.txt', $bytes);
        $this->assertSame(hash('sha256', 'hello'), ZipArchiveBuilder::checksums(['a.txt' => 'hello'])['a.txt']);
    }

    public function test_tenant_context_scopes_and_restores(): void
    {
        TenantContext::set('tenant-42');
        $this->assertSame(7, TenantContext::run(7, fn () => TenantContext::current()));
        $this->assertSame('tenant-42', TenantContext::current());
        TenantContext::clear();
        $this->assertNull(TenantContext::current());
    }
}
