<?php

namespace Rabbybubun\FilamentGdprRequests;

use Rabbybubun\FilamentGdprRequests\Filament\Resources\GdprRequestResource;
use Rabbybubun\FilamentGdprRequests\Models\GdprRequest;

/**
 * Small entry-point helper for creating requests without Filament.
 */
class GdprRequests
{
    /**
     * @param  array<string, mixed>  $attributes  Extra model attributes (notes, metadata, subject_*, ...)
     */
    public static function createExport(string $email, int|string|null $tenantId = null, array $attributes = []): GdprRequest
    {
        return self::create(GdprRequest::TYPE_EXPORT, $email, $tenantId, $attributes);
    }

    /**
     * @param  array<string, mixed>  $attributes  Extra model attributes (notes, metadata, subject_*, ...)
     */
    public static function createErasure(string $email, int|string|null $tenantId = null, array $attributes = []): GdprRequest
    {
        return self::create(GdprRequest::TYPE_ERASURE, $email, $tenantId, $attributes);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public static function create(string $type, string $email, int|string|null $tenantId = null, array $attributes = []): GdprRequest
    {
        return GdprRequest::create(array_merge($attributes, [
            'type' => $type,
            'email' => $email,
            'tenant_id' => $tenantId === null ? null : (string) $tenantId,
        ]));
    }

    /**
     * The Filament resource class name, or null when Filament is not
     * installed. Guarded with class_exists so the core package works
     * without Filament — the resource file is never loaded in that case.
     */
    public static function resourceClass(): ?string
    {
        if (! class_exists(\Filament\Resources\Resource::class)) {
            return null;
        }

        return class_exists(GdprRequestResource::class) ? GdprRequestResource::class : null;
    }
}
