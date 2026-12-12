<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Response deadline (days)
    |--------------------------------------------------------------------------
    |
    | GDPR Article 12 requires a response "without undue delay and in any
    | event within one month". New requests get deadline_at = now + this
    | many days unless a deadline is given explicitly.
    |
    */

    'deadline_days' => (int) env('GDPR_DEADLINE_DAYS', 30),

    /*
    |--------------------------------------------------------------------------
    | "Due soon" window (days)
    |--------------------------------------------------------------------------
    |
    | Used by the dueSoon() scope and `php artisan gdpr:check-deadlines`.
    |
    */

    'due_soon_days' => 7,

    /*
    |--------------------------------------------------------------------------
    | Table name
    |--------------------------------------------------------------------------
    */

    'table' => 'gdpr_requests',

    /*
    |--------------------------------------------------------------------------
    | Export callbacks
    |--------------------------------------------------------------------------
    |
    | Each entry collects one section of the data export. Keys become the
    | section names in the generated JSON / ZIP. A callback may be:
    |
    |   - a Closure:            fn (string $email, $request): array => [...]
    |   - an invokable class:   App\Gdpr\ExportOrders::class
    |   - a "Class@method" string
    |
    | Example:
    |
    |   'export_callbacks' => [
    |       'profile' => fn (string $email) => \App\Models\User::where('email', $email)->first()?->toArray() ?? [],
    |       'orders'  => \App\Gdpr\ExportOrders::class,
    |   ],
    |
    */

    'export_callbacks' => [
        // 'profile' => fn (string $email, $request): array => [],
    ],

    /*
    |--------------------------------------------------------------------------
    | Erasure callback
    |--------------------------------------------------------------------------
    |
    | Called by the erasure action. Same forms as above (Closure, invokable
    | class, or "Class@method"). It receives (string $email, $request) and
    | should delete or anonymise the subject's data. Return false (or throw)
    | to mark the request as failed; anything else marks it completed.
    |
    |   'erasure_callback' => function (string $email, $request) {
    |       \App\Models\User::where('email', $email)->delete();
    |   },
    |
    */

    'erasure_callback' => null,

    /*
    |--------------------------------------------------------------------------
    | Anonymize callback
    |--------------------------------------------------------------------------
    |
    | Same forms as above. Should anonymise (not delete) the subject's
    | data in your app — e.g. replace name/email, keep order totals.
    | Afterwards the package scrubs its own request + consent records
    | for that email (see 'anonymize.scrub_own_records').
    |
    |   'anonymize_callback' => function (string $email, $request) {
    |       \App\Models\User::where('email', $email)->update([
    |           'name' => 'Anonymized user',
    |           'email' => 'anonymized-'.md5($email).'@example.invalid',
    |       ]);
    |   },
    |
    */

    'anonymize_callback' => null,

    'anonymize' => [
        // Scrub this package's gdpr_requests + gdpr_consents rows too.
        'scrub_own_records' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Export file callbacks (ZIP archives)
    |--------------------------------------------------------------------------
    |
    | Each callback returns filename => raw contents, added under
    | files/ in the ZIP export (invoices, uploads, documents...).
    |
    |   'export_file_callbacks' => [
    |       fn (string $email) => ['invoice-1042.pdf' => Storage::get('...')],
    |   ],
    |
    */

    'export_file_callbacks' => [],

    /*
    |--------------------------------------------------------------------------
    | Consent registry
    |--------------------------------------------------------------------------
    |
    | Proof of consent (GDPR Article 7): type, policy version,
    | granted/withdrawn, IP, user-agent and a proof payload.
    | 'versions' sets the current version per type, used when a grant
    | is recorded without an explicit version.
    |
    */

    'consent' => [
        'table' => 'gdpr_consents',
        'types' => [
            'privacy_policy' => 'Privacy policy',
            'terms' => 'Terms of service',
            'marketing' => 'Marketing emails',
            'cookies_analytics' => 'Analytics cookies',
            'cookies_marketing' => 'Marketing cookies',
            'data_processing' => 'Data processing',
        ],
        'versions' => [
            // 'privacy_policy' => '2026-01',
            // 'terms' => '2.1',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | SLA reminders
    |--------------------------------------------------------------------------
    |
    | `php artisan gdpr:send-sla-reminders` (or the SendGdprSlaReminders
    | job) notifies these addresses once per level: due in 7 / 3 / 1
    | days, then overdue (repeating every repeat_overdue_days).
    |
    */

    'sla' => [
        'reminder_days' => [7, 3, 1],
        'repeat_overdue_days' => 1,
        'notify_emails' => [
            // 'privacy@example.com',
        ],
        'channels' => ['mail'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Tenancy
    |--------------------------------------------------------------------------
    |
    | tenant_id is stored on every request/consent (int or UUID).
    | Enable scoping to auto-fill tenant_id on create and scope all
    | queries to the current tenant. Resolve the tenant via
    | TenantContext::set(), the resolver callback below, or Filament
    | panel tenancy (automatic when present).
    |
    */

    'tenancy' => [
        'enabled' => false,
        'scope_queries' => false,
        'resolver' => null, // fn () => auth()->user()?->tenant_id
    ],

    /*
    |--------------------------------------------------------------------------
    | Export storage
    |--------------------------------------------------------------------------
    |
    | Where generated exports are written when using the Filament action or
    | GdprExporter::store(). Use a private disk — exports contain personal
    | data. Set 'disk' to null to only ever return contents in memory.
    |
    */

    'export' => [
        'disk' => env('GDPR_EXPORT_DISK', 'local'),
        'directory' => 'gdpr-exports',
        'format' => 'json', // 'json' or 'zip'
        'include_consents' => true, // add consent history to exports
    ],

    /*
    |--------------------------------------------------------------------------
    | Filament
    |--------------------------------------------------------------------------
    |
    | Only used when filament/filament is installed. The core package works
    | without Filament; the resource is registered only if it exists.
    |
    */

    'filament' => [
        'navigation_group' => 'Privacy',
        'navigation_sort' => 90,
        'navigation_icon' => 'heroicon-o-shield-check',
        'consent_navigation_sort' => 91,
        'widget' => true, // register the dashboard stats widget via the plugin
    ],

];
