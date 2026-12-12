# Filament GDPR Requests

GDPR **data export** (Articles 15/20) and **erasure** (Article 17) request handling for Laravel — with an optional [Filament](https://filamentphp.com) admin resource, a 30-day deadline tracker, and a full audit trail.

The core package works **without Filament**. If Filament is installed, you get a ready-made admin resource with Export / Erase actions, overdue highlighting, and a danger badge counting overdue requests.

> ⚠️ This package helps you *track and fulfil* requests. It is not legal advice, and it does not decide what data you must export or erase — your callbacks do that.

## Features

- 📥 Track `export` and `erasure` requests by email, with optional `tenant_id` (multi-tenancy friendly, int or UUID) and optional polymorphic `subject` link
- ⏰ Automatic deadline: `deadline_at = requested_at + 30 days` (configurable) — GDPR Article 12's one-month rule
- 🔁 Status workflow with enforced transitions: `pending → in_progress → completed / rejected / failed` (failed requests can be retried; completed/rejected are terminal)
- 🧾 Append-only JSON **audit trail** on every request (who did what, when)
- 📦 Export action generating **JSON** or **ZIP** (manifest + one JSON per section) from your config callbacks, stored on a private disk and downloadable
- 🗑️ Erasure action running your config callback, with confirmation in Filament and failure handling + audit either way
- 🚨 `php artisan gdpr:check-deadlines` — lists overdue and due-soon requests; schedule it daily, `--fail-on-overdue` for CI/alerting
- 🎛️ Optional Filament resource + panel plugin, guarded by `class_exists` so nothing breaks without Filament

## Installation

```bash
composer require rabbybubun/filament-gdpr-requests
```

Publish the config and migration, then migrate:

```bash
php artisan vendor:publish --tag=filament-gdpr-requests-config
php artisan vendor:publish --tag=filament-gdpr-requests-migrations
php artisan migrate
```

## Configuration

`config/filament-gdpr-requests.php`:

```php
return [
    'deadline_days' => 30,          // response deadline for new requests
    'due_soon_days' => 7,           // "due soon" window
    'table' => 'gdpr_requests',

    // Each callback returns one named section of the export.
    // Closure, invokable class, or "Class@method" — all receive ($email, $request).
    'export_callbacks' => [
        'profile' => fn (string $email) => \App\Models\User::where('email', $email)->first()?->toArray() ?? [],
        'orders'  => \App\Gdpr\ExportOrders::class,
    ],

    // Deletes/anonymises the subject. Return false or throw to mark failed.
    'erasure_callback' => function (string $email, $request) {
        \App\Models\User::where('email', $email)->delete();
    },

    'export' => [
        'disk' => 'local',          // use a PRIVATE disk — exports contain personal data
        'directory' => 'gdpr-exports',
        'format' => 'json',         // 'json' or 'zip'
    ],
];
```

## Usage

### Create requests (no Filament needed)

```php
use Rabbybubun\FilamentGdprRequests\GdprRequests;

$export  = GdprRequests::createExport('user@example.com');
$erasure = GdprRequests::createErasure('user@example.com', tenantId: $tenant->id);
```

`requested_at`, the 30-day `deadline_at`, `pending` status, and the first audit entry are set automatically.

### Fulfil requests in code

```php
use Rabbybubun\FilamentGdprRequests\Services\GdprExporter;
use Rabbybubun\FilamentGdprRequests\Services\GdprEraser;

// Generate + store + audit + mark completed:
$stored = app(GdprExporter::class)->store($export);          // ['path' => ..., 'format' => 'json']
$zip    = app(GdprExporter::class)->generate($export, 'zip'); // in-memory ['contents', 'filename', 'mime']

// Run the erasure callback (marks completed/failed, audits either way):
app(GdprEraser::class)->erase($erasure);
```

### Query scopes

```php
use Rabbybubun\FilamentGdprRequests\Models\GdprRequest;

GdprRequest::overdue()->get();        // open + deadline passed
GdprRequest::dueSoon()->get();        // open + due within due_soon_days
GdprRequest::open()->exports()->get();
GdprRequest::forTenant($tenantId)->pending()->get();

$request->isOverdue();
$request->daysRemaining();            // negative when overdue
$request->markInProgress($actorEmail);
$request->markCompleted($actorEmail);
$request->recordAudit('identity_verified', ['method' => 'email_link'], $actorEmail);
```

### Filament

Add the plugin to your panel provider:

```php
use Rabbybubun\FilamentGdprRequests\Filament\GdprRequestsPlugin;

->plugins([
    GdprRequestsPlugin::make(),
])
```

Or register the resource directly (returns `null` when Filament isn't installed):

```php
use Rabbybubun\FilamentGdprRequests\GdprRequests;

->resources(array_filter([GdprRequests::resourceClass()]))
```

You get a **Privacy → GDPR Requests** resource with type/status/overdue/due-soon filters, deadline colouring, and **Export data** / **Erase data** actions (erasure asks for confirmation first).

### Deadline check command

```bash
php artisan gdpr:check-deadlines
php artisan gdpr:check-deadlines --days=14 --fail-on-overdue
```

Schedule it daily (`routes/console.php`):

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('gdpr:check-deadlines --fail-on-overdue')->daily();
```

## Testing

Plain unit tests for the framework-free model logic (transitions, deadlines, audit trail, callback resolution) — no Laravel app needed:

```bash
php tests/run.php
# or, with dev dependencies installed:
vendor/bin/phpunit
```

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## Contributing

Issues and pull requests are welcome. Please run `php tests/run.php` before submitting.

## Security

Exports contain personal data: store them on a **private** disk, deliver them over an authenticated/expiring link, and delete them after delivery. If you discover a security issue, please email the author instead of opening a public issue.

## License

MIT — see [LICENSE](LICENSE).

---

Built by [Md. Rabby Islam](https://smrabby.com). If this package saved you time, please consider giving it a star ❤️ — it really helps!
