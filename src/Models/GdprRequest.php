<?php

namespace Rabbybubun\FilamentGdprRequests\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use InvalidArgumentException;
use Rabbybubun\FilamentGdprRequests\Support\AuditTrail;
use Rabbybubun\FilamentGdprRequests\Support\DeadlineCalculator;
use Rabbybubun\FilamentGdprRequests\Support\StatusTransitions;
use Rabbybubun\FilamentGdprRequests\Support\TenantResolver;

/**
 * A GDPR data-subject request (export or erasure).
 *
 * @property int $id
 * @property string $type
 * @property string $email
 * @property string|null $subject_type
 * @property int|string|null $subject_id
 * @property string|null $tenant_id
 * @property string $status
 * @property \Illuminate\Support\Carbon|null $requested_at
 * @property \Illuminate\Support\Carbon|null $deadline_at
 * @property \Illuminate\Support\Carbon|null $completed_at
 * @property string|null $export_path
 * @property string|null $notes
 * @property array|null $audit
 * @property array|null $metadata
 */
class GdprRequest extends Model
{
    public const TYPE_EXPORT = 'export';
    public const TYPE_ERASURE = 'erasure';
    public const TYPE_ANONYMIZATION = 'anonymization';

    public const STATUS_PENDING = StatusTransitions::PENDING;
    public const STATUS_IN_PROGRESS = StatusTransitions::IN_PROGRESS;
    public const STATUS_COMPLETED = StatusTransitions::COMPLETED;
    public const STATUS_REJECTED = StatusTransitions::REJECTED;
    public const STATUS_FAILED = StatusTransitions::FAILED;

    /** @var list<string> */
    public const TYPES = [self::TYPE_EXPORT, self::TYPE_ERASURE, self::TYPE_ANONYMIZATION];

    protected $guarded = [];

    protected $casts = [
        'requested_at' => 'datetime',
        'deadline_at' => 'datetime',
        'completed_at' => 'datetime',
        'audit' => 'array',
        'metadata' => 'array',
    ];

    public function getTable(): string
    {
        return $this->table ?? (string) config('filament-gdpr-requests.table', 'gdpr_requests');
    }

    protected static function booted(): void
    {
        static::creating(function (self $request) {
            if (! in_array($request->type, self::TYPES, true)) {
                throw new InvalidArgumentException("Unknown GDPR request type [{$request->type}].");
            }

            $request->status ??= self::STATUS_PENDING;
            $request->tenant_id ??= TenantResolver::currentId();
            if ($request->tenant_id !== null) {
                $request->tenant_id = (string) $request->tenant_id;
            }
            $request->requested_at ??= now();

            if ($request->deadline_at === null) {
                $days = (int) config('filament-gdpr-requests.deadline_days', 30);
                $request->deadline_at = DeadlineCalculator::deadlineFrom($request->requested_at, $days);
            }

            $request->audit = AuditTrail::append($request->audit, 'created', [
                'type' => $request->type,
                'deadline_at' => $request->deadline_at?->toIso8601String(),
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

    // ------------------------------------------------------------------
    // Relationships
    // ------------------------------------------------------------------

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /** Consent-registry entries for the same subject email. */
    public function consents(): HasMany
    {
        return $this->hasMany(GdprConsent::class, 'email', 'email');
    }

    // ------------------------------------------------------------------
    // Scopes
    // ------------------------------------------------------------------

    public function scopeOfType(Builder $query, string $type): Builder
    {
        return $query->where('type', $type);
    }

    public function scopeExports(Builder $query): Builder
    {
        return $query->ofType(self::TYPE_EXPORT);
    }

    public function scopeErasures(Builder $query): Builder
    {
        return $query->ofType(self::TYPE_ERASURE);
    }

    public function scopeAnonymizations(Builder $query): Builder
    {
        return $query->ofType(self::TYPE_ANONYMIZATION);
    }

    public function scopeWithStatus(Builder $query, string $status): Builder
    {
        return $query->where('status', $status);
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->withStatus(self::STATUS_PENDING);
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', [
            self::STATUS_PENDING,
            self::STATUS_IN_PROGRESS,
            self::STATUS_FAILED,
        ]);
    }

    public function scopeCompleted(Builder $query): Builder
    {
        return $query->withStatus(self::STATUS_COMPLETED);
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

    /** Open requests whose deadline has passed. */
    public function scopeOverdue(Builder $query): Builder
    {
        return $query->open()
            ->whereNotNull('deadline_at')
            ->where('deadline_at', '<', now());
    }

    /** Open requests due within the given window (default: config due_soon_days). */
    public function scopeDueSoon(Builder $query, ?int $withinDays = null): Builder
    {
        $withinDays ??= (int) config('filament-gdpr-requests.due_soon_days', 7);

        return $query->open()
            ->whereNotNull('deadline_at')
            ->whereBetween('deadline_at', [now(), now()->addDays(max(0, $withinDays))]);
    }

    // ------------------------------------------------------------------
    // State helpers
    // ------------------------------------------------------------------

    public function isExport(): bool
    {
        return $this->type === self::TYPE_EXPORT;
    }

    public function isErasure(): bool
    {
        return $this->type === self::TYPE_ERASURE;
    }

    public function isAnonymization(): bool
    {
        return $this->type === self::TYPE_ANONYMIZATION;
    }

    public function isOpen(): bool
    {
        return StatusTransitions::isOpen($this->status);
    }

    public function isOverdue(): bool
    {
        return DeadlineCalculator::isOverdue($this->deadline_at, now(), $this->isOpen());
    }

    public function isDueSoon(?int $withinDays = null): bool
    {
        $withinDays ??= (int) config('filament-gdpr-requests.due_soon_days', 7);

        return DeadlineCalculator::isDueSoon($this->deadline_at, now(), $withinDays, $this->isOpen());
    }

    public function daysRemaining(): ?int
    {
        return DeadlineCalculator::daysRemaining($this->deadline_at, now());
    }

    public function canTransitionTo(string $status): bool
    {
        return StatusTransitions::canTransition($this->status, $status);
    }

    // ------------------------------------------------------------------
    // Audit trail
    // ------------------------------------------------------------------

    /**
     * Append an entry to the audit trail and persist it.
     *
     * @param  array<string, mixed>  $context
     */
    public function recordAudit(string $action, array $context = [], ?string $actor = null): static
    {
        $this->audit = AuditTrail::append($this->audit, $action, $context, $actor);

        if ($this->exists) {
            $this->save();
        }

        return $this;
    }

    // ------------------------------------------------------------------
    // Status transitions
    // ------------------------------------------------------------------

    /**
     * Move to a new status, enforcing the transition map and auditing it.
     *
     * @param  array<string, mixed>  $context
     *
     * @throws InvalidArgumentException on a disallowed transition
     */
    public function transitionTo(string $status, ?string $actor = null, array $context = []): static
    {
        StatusTransitions::assertCanTransition($this->status, $status);

        $from = $this->status;
        $this->status = $status;

        if (in_array($status, [self::STATUS_COMPLETED, self::STATUS_REJECTED], true)) {
            $this->completed_at = now();
        }

        if ($status === self::STATUS_PENDING) {
            $this->completed_at = null;
        }

        $this->audit = AuditTrail::append(
            $this->audit,
            'status_changed',
            array_merge(['from' => $from, 'to' => $status], $context),
            $actor
        );

        if ($this->exists) {
            $this->save();
        }

        return $this;
    }

    public function markInProgress(?string $actor = null): static
    {
        return $this->transitionTo(self::STATUS_IN_PROGRESS, $actor);
    }

    public function markCompleted(?string $actor = null, array $context = []): static
    {
        return $this->transitionTo(self::STATUS_COMPLETED, $actor, $context);
    }

    public function markRejected(?string $actor = null, ?string $reason = null): static
    {
        return $this->transitionTo(
            self::STATUS_REJECTED,
            $actor,
            $reason !== null ? ['reason' => $reason] : []
        );
    }

    public function markFailed(?string $actor = null, ?string $error = null): static
    {
        return $this->transitionTo(
            self::STATUS_FAILED,
            $actor,
            $error !== null ? ['error' => $error] : []
        );
    }
}
