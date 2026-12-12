<?php

namespace Rabbybubun\FilamentGdprRequests\Support;

use DateTimeInterface;

/**
 * Pure append-only audit trail stored in the `audit` JSON column.
 *
 * Entry shape: {action: string, actor: ?string, context: array, at: ISO-8601 string}
 */
final class AuditTrail
{
    /**
     * @param  array<int, array<string, mixed>>|null  $trail
     * @param  array<string, mixed>  $context
     * @return array<int, array{action: string, actor: ?string, context: array, at: string}>
     */
    public static function append(
        ?array $trail,
        string $action,
        array $context = [],
        ?string $actor = null,
        ?DateTimeInterface $at = null
    ): array {
        $trail = array_values($trail ?? []);
        $trail[] = [
            'action' => $action,
            'actor' => $actor,
            'context' => $context,
            'at' => ($at ?? new \DateTimeImmutable)->format(DATE_ATOM),
        ];

        return $trail;
    }

    /** @param array<int, array<string, mixed>>|null $trail */
    public static function lastAction(?array $trail): ?string
    {
        if (empty($trail)) {
            return null;
        }

        $last = end($trail);

        return isset($last['action']) ? (string) $last['action'] : null;
    }
}
