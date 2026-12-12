<?php

namespace Rabbybubun\FilamentGdprRequests\Tests\Unit;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Rabbybubun\FilamentGdprRequests\Support\AuditTrail;
use Rabbybubun\FilamentGdprRequests\Support\CallbackResolver;
use Rabbybubun\FilamentGdprRequests\Support\DeadlineCalculator;

class DeadlineAndAuditTest extends TestCase
{
    public function test_default_deadline_is_thirty_days(): void
    {
        $requested = new DateTimeImmutable('2026-01-01');

        $this->assertSame('2026-01-31', DeadlineCalculator::deadlineFrom($requested)->format('Y-m-d'));
    }

    public function test_overdue_and_due_soon(): void
    {
        $now = new DateTimeImmutable('2026-01-15');

        $this->assertTrue(DeadlineCalculator::isOverdue(new DateTimeImmutable('2026-01-10'), $now, true));
        $this->assertFalse(DeadlineCalculator::isOverdue(new DateTimeImmutable('2026-01-10'), $now, false));
        $this->assertTrue(DeadlineCalculator::isDueSoon(new DateTimeImmutable('2026-01-20'), $now, 7, true));
        $this->assertSame(-5, DeadlineCalculator::daysRemaining(new DateTimeImmutable('2026-01-10'), $now));
    }

    public function test_audit_trail_appends(): void
    {
        $trail = AuditTrail::append(null, 'created', ['type' => 'erasure'], 'admin@example.com');
        $trail = AuditTrail::append($trail, 'status_changed', ['to' => 'completed']);

        $this->assertCount(2, $trail);
        $this->assertSame('admin@example.com', $trail[0]['actor']);
        $this->assertSame('status_changed', AuditTrail::lastAction($trail));
    }

    public function test_callback_resolver_accepts_closure(): void
    {
        $this->assertSame(['ok' => true], CallbackResolver::resolve(fn () => ['ok' => true])());
    }
}
