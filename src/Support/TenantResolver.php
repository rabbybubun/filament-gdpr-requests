<?php

namespace Rabbybubun\FilamentGdprRequests\Support;

/**
 * Resolves the current tenant id from, in order: TenantContext, the
 * config `tenancy.resolver` callback, and the Filament panel tenant.
 * Returns null for single-tenant apps (no scoping applied).
 */
final class TenantResolver
{
    public static function currentId(): int|string|null
    {
        if (($id = TenantContext::current()) !== null) {
            return $id;
        }

        if (function_exists('config')) {
            $resolver = config('filament-gdpr-requests.tenancy.resolver');
            if ($resolver !== null) {
                $id = CallbackResolver::resolve($resolver)();
                if ($id !== null && $id !== '') {
                    return is_object($id) ? ($id->getKey() ?? (string) $id) : $id;
                }
            }
        }

        // Filament panel tenancy, when installed and a tenant is set.
        if (class_exists(\Filament\Facades\Filament::class)) {
            try {
                $tenant = \Filament\Facades\Filament::getTenant();
                if ($tenant !== null) {
                    return method_exists($tenant, 'getKey') ? $tenant->getKey() : (string) $tenant;
                }
            } catch (\Throwable) {
                // No panel/tenant in this context (CLI, tests) — ignore.
            }
        }

        return null;
    }

    public static function scopingEnabled(): bool
    {
        return function_exists('config')
            && (bool) config('filament-gdpr-requests.tenancy.enabled', false)
            && (bool) config('filament-gdpr-requests.tenancy.scope_queries', false);
    }
}
