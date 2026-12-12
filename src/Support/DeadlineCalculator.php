<?php

namespace Rabbybubun\FilamentGdprRequests\Support;

use DateTimeImmutable;
use DateTimeInterface;

/**
 * Pure deadline maths (no framework dependencies, unit-testable).
 */
final class DeadlineCalculator
{
    public static function deadlineFrom(DateTimeInterface $requestedAt, int $days = 30): DateTimeImmutable
    {
        $days = max(0, $days);

        return DateTimeImmutable::createFromInterface($requestedAt)->modify("+{$days} days");
    }

    public static function isOverdue(?DateTimeInterface $deadline, DateTimeInterface $now, bool $isOpen = true): bool
    {
        return $isOpen && $deadline !== null && $deadline < $now;
    }

    public static function isDueSoon(
        ?DateTimeInterface $deadline,
        DateTimeInterface $now,
        int $withinDays = 7,
        bool $isOpen = true
    ): bool {
        if (! $isOpen || $deadline === null) {
            return false;
        }

        $limit = DateTimeImmutable::createFromInterface($now)->modify('+'.max(0, $withinDays).' days');

        return $deadline >= $now && $deadline <= $limit;
    }

    /** Whole days remaining; negative when overdue, null without a deadline. */
    public static function daysRemaining(?DateTimeInterface $deadline, DateTimeInterface $now): ?int
    {
        if ($deadline === null) {
            return null;
        }

        $diff = $now->diff($deadline);
        $days = (int) $diff->days;

        return $diff->invert === 1 ? -$days : $days;
    }
}
