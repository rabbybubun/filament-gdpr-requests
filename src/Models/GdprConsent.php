<?php

namespace Rabbybubun\FilamentGdprRequests\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Rabbybubun\FilamentGdprRequests\Support\AuditTrail;
use Rabbybubun\FilamentGdprRequests\Support\ConsentState;
use Rabbybubun\FilamentGdprRequests\Support\TenantResolver;

/**
 * One consent-registry entry: proof that a subject granted or withdrew
 * a specific consent (type + policy version) at a specific time, with
 * the IP / user-agent / proof payload captured at that moment.
 *
 * Rows are never deleted on withdrawal — the registry is the evidence.
 *
 * @property int $id
 * @property string $email
 * @property string|null $tenant_id
 * @property string $consent_type
 * @property string|null $version
 * @property string $status
 * @property \Illuminate\Support\Carbon|null $granted_at
 * @property \Illuminate\Support\Carbon|null $withdrawn_at
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property array|null $proof
 * @property array|null $audit
 * @property array|null $metadata
 */
class GdprConsent extends Model
{
    public const STATUS_GRANTED = ConsentState::GRANTED;
    public const STATUS_WITHDRAWN = ConsentState::WITHDRAWN;

    protected $guarded = [];

    protected $casts = [
        'granted_at' => 'datetime',
        'withdrawn_at' => 'datetime',
        'proof' => 'array',
        'audit' => 'array',
        'metadata' => 'array',
    ];

    public function getTable(): string
    {
        return $this->table ?? (string) config('filament-gdpr-requests.consent.table', 'gdpr_consents');
    }

    protected static function booted(): void
    {
        static::creating(function (self $consent) {
            ConsentState::assertValidStatus($consent->status ?? self::STATUS_GRANTED);
            $consent->status ??= self::STATUS_GRANTED;
            $consent->tenant_id ??= TenantResolver::currentId();
            if ($consent->tenant_id !== null) {
                $consent->tenant_id = (string) $consent->tenant_id;
            }
            $consent->proof = ConsentState::normalizeProof((array) $consent->proof);

            if ($consent->status === self::STATUS_GRANTED) {
                $consent->granted_at ??= now();
            } else {
                $consent->withdrawn_at ??= now();
            }

            $consent->audit = AuditTrail::append($consent->audit, 'consent_'.$consent->status, [
                'consent_type' => $consent->consent_type,
                'version' => $consent->version,
            ]);
        });

        if (TenantResolver::scopingEnabled()) {
            static::addGlobalScope('gdpr_tenant', function (Builder $query) {
                if (($tenantId = TenantResolver::currentId()) !== null) {
                    $query->where('tenant_id', (string) $tenantId);
                }
            });
        }
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    // ------------------------------------------------------------------
    // Recording consent
    // ------------------------------------------------------------------

    /**
     * Record a grant. IP / user-agent default to the current request
     * when available; pass them explicitly in jobs/CLI contexts.
     *
     * @param  array<string, mixed>  $proof   source, url, form, wording, ...
     * @param  array<string, mixed>  $attributes
     */
    public static function grant(
        string $email,
        string $consentType,
        ?string $version = null,
        array $proof = [],
        int|string|null $tenantId = null,
        array $attributes = []
    ): static {
        return static::record(self::STATUS_GRANTED, $email, $consentType, $version, $proof, $tenantId, $attributes);
    }

    /** @param array<string, mixed> $proof @param array<string, mixed> $attributes */
    public static function withdraw(
        string $email,
        string $consentType,
        ?string $version = null,
        array $proof = [],
        int|string|null $tenantId = null,
        array $attributes = []
    ): static {
        return static::record(self::STATUS_WITHDRAWN, $email, $consentType, $version, $proof, $tenantId, $attributes);
    }

    /** @param array<string, mixed> $proof @param array<string, mixed> $attributes */
    protected static function record(
        string $status,
        string $email,
        string $consentType,
        ?string $version,
        array $proof,
        int|string|null $tenantId,
        array $attributes
    ): static {
        $request = function_exists('request') ? request() : null;

        return static::create(array_merge([
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
        ], $attributes, [
            'email' => $email,
            'consent_type' => $consentType,
            'version' => $version ?? config('filament-gdpr-requests.consent.versions.'.$consentType),
            'status' => $status,
            'proof' => $proof,
            'tenant_id' => $tenantId === null ? null : (string) $tenantId,
        ]));
    }

    /** Latest status for an email + type, or null if never recorded. */
    public static function latestStatus(
        string $email,
        string $consentType,
        int|string|null $tenantId = null
    ): ?string {
        $latest = static::query()
            ->forEmail($email)
            ->ofType($consentType)
            ->when($tenantId !== null, fn (Builder $q) => $q->forTenant($tenantId))
            ->latest('id')
            ->first();

        return ConsentState::effectiveStatus($latest?->status);
    }

    public static function hasConsent(
        string $email,
        string $consentType,
        int|string|null $tenantId = null
    ): bool {
        return static::latestStatus($email, $consentType, $tenantId) === self::STATUS_GRANTED;
    }

    // ------------------------------------------------------------------
    // Scopes
    // ------------------------------------------------------------------

    public function scopeForEmail(Builder $query, string $email): Builder
    {
        return $query->where('email', $email);
    }

    public function scopeOfType(Builder $query, string $consentType): Builder
    {
        return $query->where('consent_type', $consentType);
    }

    public function scopeGranted(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_GRANTED);
    }

    public function scopeWithdrawn(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_WITHDRAWN);
    }

    public function scopeForTenant(Builder $query, int|string|null $tenantId): Builder
    {
        return $tenantId === null
            ? $query->whereNull('tenant_id')
            : $query->where('tenant_id', (string) $tenantId);
    }

    public function scopeForCurrentTenant(Builder $query): Builder
    {
        $tenantId = TenantResolver::currentId();

        return $tenantId === null ? $query : $query->forTenant($tenantId);
    }

    // ------------------------------------------------------------------
    // State
    // ------------------------------------------------------------------

    public function isGranted(): bool
    {
        return $this->status === self::STATUS_GRANTED;
    }

    public function isWithdrawn(): bool
    {
        return $this->status === self::STATUS_WITHDRAWN;
    }

    /**
     * Withdraw this entry in place (admin action). Prefer
     * GdprConsent::withdraw() for a new registry entry; this keeps the
     * original grant evidence in the audit trail either way.
     */
    public function markWithdrawn(?string $actor = null): static
    {
        if (! ConsentState::canWithdraw($this->status)) {
            return $this;
        }

        $this->status = self::STATUS_WITHDRAWN;
        $this->withdrawn_at = now();
        $this->audit = AuditTrail::append($this->audit, 'consent_withdrawn', [], $actor);
        $this->save();

        return $this;
    }

    public function markGranted(?string $actor = null): static
    {
        if (! ConsentState::canGrant($this->status)) {
            return $this;
        }

        $this->status = self::STATUS_GRANTED;
        $this->granted_at = now();
        $this->withdrawn_at = null;
        $this->audit = AuditTrail::append($this->audit, 'consent_granted', [], $actor);
        $this->save();

        return $this;
    }
}
