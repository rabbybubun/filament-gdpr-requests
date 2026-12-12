# Filament GDPR Requests

GDPR **DSAR inbox** for Laravel — data **export** (Articles 15/20), **erasure** (Article 17) and
**anonymization** requests, a **consent registry** (Article 7), 30-day **SLA deadlines with reminders**,
**tenant scoping**, a dashboard widget and a full **audit trail** — with optional
[Filament](https://filamentphp.com) admin resources.

The core package works **without Filament**. If Filament is installed, you get ready-made
**Privacy → GDPR Requests** and **Privacy → Consent Registry** resources, Export / Erase / Anonymize
actions, overdue highlighting, a danger badge counting overdue requests, and a dashboard stats widget.

> ⚠️ This package helps you *track and fulfil* requests. It is not legal advice, and it does not decide
> what data you must export, erase or anonymize — your callbacks do that.

![GDPR dashboard widget and request inbox (demo data)](screenshots/gdpr-dashboard.png)

## Features

- 📥 Track `export`, `erasure` and `anonymization` requests by email, with optional `tenant_id`
  (multi-tenancy friendly, int or UUID) and optional polymorphic `subject` link
- ✅ **Consent registry**: consent type, policy version, granted/withdrawn, IP, user-agent and a proof
  payload (source, URL, form, wording hash) — withdrawal keeps the row as evidence
- ⏰ Automatic deadline: `deadline_at = requested_at + 30 days` (configurable) — GDPR Article 12's one-month rule
- 🔁 Status workflow with enforced transitions: `pending → in_progress → completed / rejected / failed`
  (failed requests can be retried; completed/rejected are terminal)
- 🧾 Append-only JSON **audit trail** on every request and consent record (who did what, when)
- 📦 **Full export ZIP archive**: `README.txt`, `manifest.json` with SHA-256 checksums, `data.json`,
  one JSON per section, consent history, and attached files — works **without ext-zip**
  (built-in pure-PHP ZIP writer), or plain JSON
- 🗑️ Erasure action running your config callback, with confirmation in Filament and audit either way
- 🕶️ **Anonymize action** with confirmation + type-the-email check: your callback anonymizes app data,
  then the package scrubs its own request + consent records for that email
- 🚨 `php artisan gdpr:check-deadlines` — lists overdue and due-soon requests; `--fail-on-overdue` for CI/alerting
- 📧 **SLA reminders**: `php artisan gdpr:send-sla-reminders` + queued job + mail notification —
  due in 7/3/1 days, then overdue; one reminder per level, never spammy
- 🏢 **Tenant support**: opt-in query scoping + tenant auto-fill via `TenantContext`, a config resolver,
  or Filament panel tenancy
- 🎛️ Optional Filament resources, panel plugin and **dashboard widget** (open / overdue / due-soon /
  completed counts + recent requests), guarded by `class_exists` so nothing breaks without Filament

## Screenshots / demo

- Dashboard + inbox preview above (`screenshots/gdpr-dashboard.png`, demo data)
- Standalone responsive demo page: [`docs/demo.html`](docs/demo.html) — open it in any browser,
  it adapts from desktop down to a 390px phone

## Installation

```bash
composer require rabbybubun/filament-gdpr-requests
```

Publish the config and migrations, then migrate:

```bash
php artisan vendor:publish --tag=filament-gdpr-requests-config
php artisan vendor:publish --tag=filament-gdpr-requests-migrations
php artisan migrate
```

This creates `gdpr_requests` and `gdpr_consents`. Upgrading from 0.1.0? Publish migrations again —
only the new consent migration is added.

## Configuration

`config/filament-gdpr-requests.php` (abridged):

```php
return [
    'deadline_days' => 30,
    'due_soon_days' => 7,
    'table' => 'gdpr_requests',

    // Each callback returns one named section of the export.
    'export_callbacks' => [
        'profile' => fn (string $email) => \App\Models\User::where('email', $email)->first()?->toArray() ?? [],
        'orders'  => \App\Gdpr\ExportOrders::class,
    ],

    // Files for the ZIP archive: filename => raw contents.
    'export_file_callbacks' => [
        // fn (string $email) => ['invoice.pdf' => Storage::get('...')],
    ],

    'erasure_callback' => function (string $email, $request) {
        \App\Models\User::where('email', $email)->delete();
    },

    'anonymize_callback' => function (string $email, $request) {
        \App\Models\User::where('email', $email)->update([
            'name' => 'Anonymized user',
            'email' => 'anonymized-'.md5($email).'@example.invalid',
        ]);
    },

    'export' => [
        'disk' => 'local',       // use a PRIVATE disk — exports contain personal data
        'directory' => 'gdpr-exports',
        'format' => 'zip',       // 'json' or 'zip'
        'include_consents' => true,
    ],

    'consent' => [
        'table' => 'gdpr_consents',
        'types' => [/* privacy_policy, terms, marketing, cookies_* ... */],
        'versions' => ['privacy_policy' => '2026-01'],
    ],

    'sla' => [
        'reminder_days' => [7, 3, 1],
        'repeat_overdue_days' => 1,
        'notify_emails' => ['privacy@example.com'],
    ],

    'tenancy' => [
        'enabled' => false,
        'scope_queries' => false,
        'resolver' => null, // fn () => auth()->user()?->tenant_id
    ],
];
```

Callbacks may be a Closure, an invokable class, or a `"Class@method"` string; all receive `($email, $request)`.

## Usage

### Create requests (no Filament needed)

```php
use Rabbybubun\FilamentGdprRequests\GdprRequests;

$export  = GdprRequests::createExport('user@example.com');
$erasure = GdprRequests::createErasure('user@example.com', tenantId: $tenant->id);
$anon    = GdprRequests::createAnonymization('user@example.com');
```

`requested_at`, the 30-day `deadline_at`, `pending` status, and the first audit entry are set automatically.

### Consent registry

```php
use Rabbybubun\FilamentGdprRequests\GdprRequests;

// At signup / checkout / cookie banner (IP + user-agent captured automatically):
GdprRequests::recordConsent('user@example.com', 'marketing', '2026-01', [
    'source' => 'checkout',
    'url' => url()->current(),
    'wording' => 'Email me offers and news',
]);

GdprRequests::withdrawConsent('user@example.com', 'marketing');

if (GdprRequests::hasConsent('user@example.com', 'marketing')) {
    // latest record wins — safe to send marketing email
}
```

### Fulfil requests in code

```php
use Rabbybubun\FilamentGdprRequests\Services\GdprAnonymizer;
use Rabbybubun\FilamentGdprRequests\Services\GdprEraser;
use Rabbybubun\FilamentGdprRequests\Services\GdprExporter;

// Full ZIP archive (README + manifest/checksums + sections + consents + files):
$zip = app(GdprExporter::class)->generate($export, 'zip'); // ['contents', 'filename', 'mime', 'format']
$stored = app(GdprExporter::class)->store($export);        // store + audit + mark completed

app(GdprEraser::class)->erase($erasure);                   // erasure callback
app(GdprAnonymizer::class)->anonymize($anon);              // anonymize callback + scrub own records
```

### SLA reminders

```bash
php artisan gdpr:send-sla-reminders --dry-run   # preview
php artisan gdpr:send-sla-reminders             # send to sla.notify_emails
php artisan gdpr:check-deadlines --fail-on-overdue
```

Schedule daily (`routes/console.php`):

```php
use Illuminate\Support\Facades\Schedule;
use Rabbybubun\FilamentGdprRequests\Jobs\SendGdprSlaReminders;

Schedule::command('gdpr:send-sla-reminders')->dailyAt('09:00');
// or queued: Schedule::job(new SendGdprSlaReminders)->dailyAt('09:00');
```

### Tenant scoping

```php
use Rabbybubun\FilamentGdprRequests\Support\TenantContext;

// config: 'tenancy' => ['enabled' => true, 'scope_queries' => true]
TenantContext::set($tenant->id);          // e.g. in middleware
TenantContext::run($tenant->id, fn () => GdprRequest::overdue()->get());
```

With Filament panel tenancy the current tenant is detected automatically.

### Query scopes

```php
use Rabbybubun\FilamentGdprRequests\Models\GdprConsent;
use Rabbybubun\FilamentGdprRequests\Models\GdprRequest;

GdprRequest::overdue()->get();
GdprRequest::dueSoon()->get();
GdprRequest::open()->anonymizations()->get();
GdprRequest::forTenant($tenantId)->pending()->get();
GdprConsent::forEmail($email)->granted()->get();

$request->isOverdue();
$request->daysRemaining();            // negative when overdue
$request->recordAudit('identity_verified', ['method' => 'email_link'], $actorEmail);
```

### Filament

Add the plugin to your panel provider — it registers both resources and the dashboard widget:

```php
use Rabbybubun\FilamentGdprRequests\Filament\GdprRequestsPlugin;

->plugins([
    GdprRequestsPlugin::make(),
])
```

Or register pieces directly (each returns `null` when Filament isn't installed):

```php
use Rabbybubun\FilamentGdprRequests\GdprRequests;

->resources(array_filter([GdprRequests::resourceClass(), GdprRequests::consentResourceClass()]))
->widgets(array_filter([GdprRequests::widgetClass()]))
```

## Testing

Plain unit tests for the framework-free logic (transitions, deadlines, audit trail, consent rules,
anonymizer, SLA policy, ZIP builder, tenant context) — no Laravel app needed:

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

Exports contain personal data: store them on a **private** disk, deliver them over an authenticated/expiring
link, and delete them after delivery. If you discover a security issue, please email the author instead of
opening a public issue.

## License

MIT — see [LICENSE](LICENSE).

---

Built by [Md. Rabby Islam](https://smrabby.com). If this package saved you time, please consider giving it a star ❤️ — it really helps!
