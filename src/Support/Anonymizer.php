<?php

namespace Rabbybubun\FilamentGdprRequests\Support;

/**
 * Pure anonymisation helpers (no framework dependencies, unit-testable).
 *
 * Anonymisation keeps rows/statistics usable while removing anything
 * that identifies the person — unlike erasure, which deletes.
 */
final class Anonymizer
{
    /** Deterministic, non-reversible replacement email for a subject. */
    public static function email(string $email, int|string|null $id = null): string
    {
        $seed = $id !== null ? (string) $id : strtolower(trim($email));

        return 'anonymized-'.substr(hash('sha256', $seed), 0, 16).'@example.invalid';
    }

    public static function name(?string $name = null): string
    {
        return 'Anonymized user';
    }

    /** Mask the host part of an IPv4/IPv6 address, keep the network. */
    public static function ip(?string $ip): ?string
    {
        if ($ip === null || $ip === '') {
            return $ip;
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $parts = explode('.', $ip);

            return $parts[0].'.'.$parts[1].'.'.$parts[2].'.0';
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $packed = inet_pton($ip);
            if ($packed !== false) {
                // Zero the last 80 bits (host identifier).
                $masked = substr($packed, 0, 6).str_repeat("\0", 10);

                return inet_ntop($masked) ?: null;
            }
        }

        return null;
    }

    /**
     * Scrub known identifying fields from an attribute array.
     * Unknown fields are left alone — the app callback decides the rest.
     *
     * @param  array<string, mixed>  $attributes
     * @param  list<string>  $extraFields  fields to null out
     * @return array<string, mixed>
     */
    public static function scrub(array $attributes, array $extraFields = []): array
    {
        foreach ($attributes as $key => $value) {
            $lower = strtolower((string) $key);

            if ($lower === 'email' && is_string($value)) {
                $attributes[$key] = self::email($value, $attributes['id'] ?? null);
            } elseif (in_array($lower, ['name', 'full_name', 'first_name', 'last_name', 'username'], true) && $value !== null) {
                $attributes[$key] = self::name(is_string($value) ? $value : null);
            } elseif (in_array($lower, ['ip', 'ip_address', 'last_login_ip'], true)) {
                $attributes[$key] = self::ip(is_string($value) ? $value : null);
            } elseif (in_array($lower, [
                'phone', 'mobile', 'address', 'date_of_birth', 'dob',
                'user_agent', 'notes', 'password', 'remember_token',
            ], true) && $value !== null) {
                $attributes[$key] = null;
            }
        }

        foreach ($extraFields as $field) {
            if (array_key_exists($field, $attributes)) {
                $attributes[$field] = null;
            }
        }

        return $attributes;
    }
}
