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
    ],

];
