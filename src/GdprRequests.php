<?php

namespace Rabbybubun\FilamentGdprRequests;

use Rabbybubun\FilamentGdprRequests\Filament\Resources\GdprConsentResource;
use Rabbybubun\FilamentGdprRequests\Filament\Resources\GdprRequestResource;
use Rabbybubun\FilamentGdprRequests\Filament\Widgets\GdprStatsWidget;
use Rabbybubun\FilamentGdprRequests\Models\GdprConsent;
use Rabbybubun\FilamentGdprRequests\Models\GdprRequest;

/**
 * Small entry-point helper for creating requests and recording
 * consent without Filament.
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

    /** @param array<string, mixed> $attributes */
    public static function createErasure(string $email, int|string|null $tenantId = null, array $attributes = []): GdprRequest
    {
        return self::create(GdprRequest::TYPE_ERASURE, $email, $tenantId, $attributes);
    }

    /** @param array<string, mixed> $attributes */
    public static function createAnonymization(string $email, int|string|null $tenantId = null, array $attributes = []): GdprRequest
    {
        return self::create(GdprRequest::TYPE_ANONYMIZATION, $email, $tenantId, $attributes);
    }

    /** @param array<string, mixed> $attributes */
    public static function create(string $type, string $email, int|string|null $tenantId = null, array $attributes = []): GdprRequest
    {
        return GdprRequest::create(array_merge($attributes, [
            'type' => $type,
            'email' => $email,
            'tenant_id' => $tenantId === null ? null : (string) $tenantId,
        ]));
    }

    // ------------------------------------------------------------------
    // Consent registry
    // ------------------------------------------------------------------

    /** @param array<string, mixed> $proof @param array<string, mixed> $attributes */
    public static function recordConsent(
        string $email,
        string $consentType,
        ?string $version = null,
        array $proof = [],
        int|string|null $tenantId = null,
        array $attributes = []
    ): GdprConsent {
        return GdprConsent::grant($email, $consentType, $version, $proof, $tenantId, $attributes);
    }

    /** @param array<string, mixed> $proof @param array<string, mixed> $attributes */
    public static function withdrawConsent(
        string $email,
        string $consentType,
        ?string $version = null,
        array $proof = [],
        int|string|null $tenantId = null,
        array $attributes = []
    ): GdprConsent {
        return GdprConsent::withdraw($email, $consentType, $version, $proof, $tenantId, $attributes);
    }

    public static function hasConsent(string $email, string $consentType, int|string|null $tenantId = null): bool
    {
        return GdprConsent::hasConsent($email, $consentType, $tenantId);
    }

    // ------------------------------------------------------------------
    // Filament (optional)
    // ------------------------------------------------------------------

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

    public static function consentResourceClass(): ?string
    {
        if (! class_exists(\Filament\Resources\Resource::class)) {
            return null;
        }

        return class_exists(GdprConsentResource::class) ? GdprConsentResource::class : null;
    }

    public static function widgetClass(): ?string
    {
        if (! class_exists(\Filament\Widgets\Widget::class)) {
            return null;
        }

        return class_exists(GdprStatsWidget::class) ? GdprStatsWidget::class : null;
    }
}
