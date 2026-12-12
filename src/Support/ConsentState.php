<?php

namespace Rabbybubun\FilamentGdprRequests\Support;

use InvalidArgumentException;

/**
 * Pure consent-registry rules (no framework dependencies, unit-testable).
 *
 * A consent record proves *what* was agreed (type + policy version),
 * *when* (granted_at / withdrawn_at) and *how* (proof: source, URL,
 * form wording hash, IP, user agent). Withdrawal never deletes the
 * record — GDPR Article 7(1) requires you to be able to demonstrate
 * that consent was given, and Article 7(3) that withdrawal was honoured.
 */
final class ConsentState
{
    public const GRANTED = 'granted';
    public const WITHDRAWN = 'withdrawn';

    /** @var list<string> */
    public const STATUSES = [self::GRANTED, self::WITHDRAWN];

    /** Built-in consent types; apps may add their own via config. */
    public const TYPES = [
        'privacy_policy' => 'Privacy policy',
        'terms' => 'Terms of service',
        'marketing' => 'Marketing emails',
        'cookies_analytics' => 'Analytics cookies',
        'cookies_marketing' => 'Marketing cookies',
        'data_processing' => 'Data processing',
    ];

    public static function isValidStatus(string $status): bool
    {
        return in_array($status, self::STATUSES, true);
    }

    /** @throws InvalidArgumentException */
    public static function assertValidStatus(string $status): void
    {
        if (! self::isValidStatus($status)) {
            throw new InvalidArgumentException("Unknown consent status [{$status}].");
        }
    }

    public static function canWithdraw(string $status): bool
    {
        return $status === self::GRANTED;
    }

    public static function canGrant(string $status): bool
    {
        return $status === self::WITHDRAWN;
    }

    /**
     * Normalise a proof payload: keep only known, scalar-ish evidence
     * keys so the JSON column stays small and predictable.
     *
     * @param  array<string, mixed>  $proof
     * @return array<string, mixed>
     */
    public static function normalizeProof(array $proof): array
    {
        $allowed = ['source', 'url', 'form', 'wording', 'wording_hash', 'locale', 'method'];
        $normalized = [];

        foreach ($allowed as $key) {
            if (isset($proof[$key]) && is_scalar($proof[$key])) {
                $normalized[$key] = (string) $proof[$key];
            }
        }

        // Any extra scalar evidence is kept under "extra" rather than dropped.
        foreach ($proof as $key => $value) {
            if (! in_array($key, $allowed, true) && is_scalar($value)) {
                $normalized['extra'][(string) $key] = $value;
            }
        }

        if (isset($normalized['wording']) && ! isset($normalized['wording_hash'])) {
            $normalized['wording_hash'] = hash('sha256', $normalized['wording']);
        }

        return $normalized;
    }

    /** Latest record wins: granted only if the newest entry is granted. */
    public static function effectiveStatus(?string $latestStatus): ?string
    {
        return $latestStatus !== null && self::isValidStatus($latestStatus) ? $latestStatus : null;
    }
}
