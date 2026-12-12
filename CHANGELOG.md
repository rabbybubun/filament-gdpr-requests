# Changelog

All notable changes to `rabbybubun/filament-gdpr-requests` will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [0.2.1] - 2026-12-12

### Fixed

- Require PHP ^8.2 and Laravel 11/12 in `composer.json` (Laravel 10's Carbon 2 dependency is blocked by security advisories on PHP 8.1), and run CI on PHP 8.2–8.4. This change landed after v0.2.0 was published, so it is released as v0.2.1 — Packagist stable versions are immutable and the moved v0.2.0 tag was blocked.

## [0.2.0] - 2026-12-12

### Added

- **Consent registry** (GDPR Article 7): `gdpr_consents` migration + `GdprConsent` model — consent type, policy version, granted/withdrawn, IP, user-agent and a normalized proof payload (source/url/form/wording hash). `GdprRequests::recordConsent()` / `withdrawConsent()` / `hasConsent()`, latest-status-wins checks, and a Filament **Consent Registry** resource with grant/withdraw actions. Withdrawal keeps the row as proof.
- **Full data-export ZIP archive**: `README.txt`, `manifest.json` with SHA-256 checksums per file, `data.json`, one JSON per section under `sections/`, consent history (`sections/consents.json`), and attached files from new `export_file_callbacks` under `files/`. Works **without ext-zip** via a built-in pure-PHP ZIP writer.
- **Anonymization**: new `anonymization` request type, `GdprAnonymizer` service (config `anonymize_callback`, then scrubs the package's own request + consent records), and a Filament **Anonymize** action with confirmation + type-the-email check. Every outcome is audited; audit entries never contain the original email.
- **SLA reminders**: `php artisan gdpr:send-sla-reminders` (`--dry-run`, `--force`), queued `SendGdprSlaReminders` job, and `GdprSlaReminderNotification` (mail). One reminder per level (due in 7/3/1 days, then overdue repeating on a configurable cadence) — no spam when run hourly.
- **Tenant support**: opt-in query scoping (`tenancy.enabled` + `tenancy.scope_queries`) with tenant auto-fill on create. Resolve the tenant via `TenantContext::set()`, a config `tenancy.resolver` callback, or Filament panel tenancy. Filament resources + widget are tenant-scoped when enabled.
- **Dashboard widget**: `GdprStatsWidget` — open / overdue / due-soon / completed (30d) counts plus recent requests, responsive down to mobile widths. Registered by the plugin (disable with `filament.widget=false`); publishable view (`filament-gdpr-requests-views`).
- Demo page (`docs/demo.html`, responsive) and dashboard screenshot (`screenshots/gdpr-dashboard.png`).
- Requires PHP ^8.2 and Laravel 11/12 (Laravel 10's Carbon 2 dependency is blocked by security advisories); CI matrix PHP 8.2–8.4.
- Tests: 73 plain unit checks (`php tests/run.php`) + PHPUnit suites for consent, anonymizer, SLA policy, ZIP builder and tenant context.

## [0.1.0] - 2026-12-12

### Added

- `gdpr_requests` migration: `type` (export/erasure), `email`, polymorphic `subject`, nullable `tenant_id`, `status`, `requested_at` / `deadline_at` / `completed_at`, `export_path`, `notes`, JSON `audit` trail and `metadata`.
- `GdprRequest` model with casts, scopes (`overdue`, `dueSoon`, `open`, `pending`, `completed`, `exports`, `erasures`, `forTenant`, `ofType`, `withStatus`), enforced status transitions, and `recordAudit()` audit-trail method.
- Automatic deadline from config `deadline_days` (default 30).
- `GdprExporter` service: JSON and ZIP exports built from config `export_callbacks`, stored on a configured disk with audit + completion.
- `GdprEraser` service: runs the config `erasure_callback` with failure handling and audit.
- `gdpr:check-deadlines` Artisan command (`--days`, `--fail-on-overdue`).
- Optional Filament resource and panel plugin, guarded by `class_exists` so the package works without Filament.
- Plain unit tests (`php tests/run.php`) plus PHPUnit tests for the framework-free logic.
- CI workflow (PHP 8.1–8.3 lint + tests).
