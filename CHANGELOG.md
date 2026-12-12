# Changelog

All notable changes to `rabbybubun/filament-gdpr-requests` will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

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
