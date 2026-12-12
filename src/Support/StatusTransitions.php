<?php

namespace Rabbybubun\FilamentGdprRequests\Support;

use InvalidArgumentException;

/**
 * Pure status-transition rules (no framework dependencies, unit-testable).
 */
final class StatusTransitions
{
    public const PENDING = 'pending';
    public const IN_PROGRESS = 'in_progress';
    public const COMPLETED = 'completed';
    public const REJECTED = 'rejected';
    public const FAILED = 'failed';

    /** @var array<string, list<string>> */
    public const MAP = [
        self::PENDING => [self::IN_PROGRESS, self::COMPLETED, self::REJECTED, self::FAILED],
        self::IN_PROGRESS => [self::COMPLETED, self::REJECTED, self::FAILED, self::PENDING],
        // A failed request may be retried.
        self::FAILED => [self::PENDING, self::IN_PROGRESS],
        // Terminal states.
        self::COMPLETED => [],
        self::REJECTED => [],
    ];

    /** @return list<string> */
    public static function all(): array
    {
        return array_keys(self::MAP);
    }

    public static function isValid(string $status): bool
    {
        return array_key_exists($status, self::MAP);
    }

    public static function isTerminal(string $status): bool
    {
        return self::isValid($status) && self::MAP[$status] === [];
    }

    public static function isOpen(string $status): bool
    {
        return in_array($status, [self::PENDING, self::IN_PROGRESS, self::FAILED], true);
    }

    public static function canTransition(string $from, string $to): bool
    {
        if (! self::isValid($from) || ! self::isValid($to)) {
            return false;
        }

        return $from === $to || in_array($to, self::MAP[$from], true);
    }

    /** @throws InvalidArgumentException when the transition is not allowed */
    public static function assertCanTransition(string $from, string $to): void
    {
        if (! self::isValid($to)) {
            throw new InvalidArgumentException("Unknown GDPR request status [{$to}].");
        }

        if (! self::canTransition($from, $to)) {
            throw new InvalidArgumentException(
                "Cannot transition GDPR request from [{$from}] to [{$to}]."
            );
        }
    }
}
