<?php

namespace Rabbybubun\FilamentGdprRequests\Support;

/**
 * Current-tenant holder for query scoping (framework-light, testable).
 *
 * Resolution order (see TenantResolver usage in the models):
 *   1. an explicitly set context  — TenantContext::set($tenantId)
 *   2. the config resolver callback (tenancy.resolver)
 *   3. the Filament panel tenant, when Filament tenancy is in use
 *
 * Scoping is opt-in (tenancy.scope_queries) so single-tenant apps and
 * cross-tenant admin panels keep seeing every request by default.
 */
final class TenantContext
{
    private static int|string|null $tenantId = null;

    public static function set(int|string|null $tenantId): void
    {
        self::$tenantId = $tenantId;
    }

    public static function current(): int|string|null
    {
        return self::$tenantId;
    }

    public static function clear(): void
    {
        self::$tenantId = null;
    }

    /** Run $callback with $tenantId as the current tenant, then restore. */
    public static function run(int|string|null $tenantId, callable $callback): mixed
    {
        $previous = self::$tenantId;
        self::$tenantId = $tenantId;

        try {
            return $callback();
        } finally {
            self::$tenantId = $previous;
        }
    }
}
