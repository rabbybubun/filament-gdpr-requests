<?php

namespace Rabbybubun\FilamentGdprRequests\Support;

use DateTimeImmutable;
use DateTimeInterface;

/**
 * Pure SLA-reminder policy (no framework dependencies, unit-testable).
 *
 * Reminder levels, most urgent first: overdue, then due within each
 * configured threshold (default 1, 3 and 7 days). A request is reminded
 * once per level; overdue requests repeat every $repeatOverdueDays.
 */
final class SlaReminderPolicy
{
    public const LEVEL_OVERDUE = 'overdue';

    /**
     * @param  list<int>  $reminderDays  e.g. [7, 3, 1]
     * @return string|null  'overdue', 'due_1d', 'due_3d', 'due_7d' or null
     */
    public static function levelFor(
        ?DateTimeInterface $deadline,
        DateTimeInterface $now,
        array $reminderDays = [7, 3, 1],
        bool $isOpen = true
    ): ?string {
        if (! $isOpen || $deadline === null) {
            return null;
        }

        if ($deadline < $now) {
            return self::LEVEL_OVERDUE;
        }

        $thresholds = array_values(array_unique(array_map('intval', $reminderDays)));
        sort($thresholds); // smallest (most urgent) first

        foreach ($thresholds as $days) {
            $limit = DateTimeImmutable::createFromInterface($now)->modify('+'.max(0, $days).' days');
            if ($deadline <= $limit) {
                return 'due_'.$days.'d';
            }
        }

        return null;
    }

    /**
     * Should a reminder be sent now, given the last one recorded in
     * request metadata ({level, at})?
     *
     * @param  array{level?: string, at?: string}|null  $lastReminder
     */
    public static function shouldRemind(
        ?string $level,
        ?array $lastReminder,
        DateTimeInterface $now,
        int $repeatOverdueDays = 1
    ): bool {
        if ($level === null) {
            return false;
        }

        if (empty($lastReminder['level'])) {
            return true;
        }

        if ($lastReminder['level'] !== $level) {
            return true; // escalated to a more urgent level
        }

        // Same level: only overdue reminders repeat, on the repeat cadence.
        if ($level !== self::LEVEL_OVERDUE || $repeatOverdueDays <= 0) {
            return false;
        }

        $lastAt = isset($lastReminder['at']) ? strtotime((string) $lastReminder['at']) : false;
        if ($lastAt === false) {
            return true;
        }

        return ($now->getTimestamp() - $lastAt) >= $repeatOverdueDays * 86400;
    }
}
