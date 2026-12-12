<?php

namespace Rabbybubun\FilamentGdprRequests\Services;

use Illuminate\Support\Facades\Storage;
use Rabbybubun\FilamentGdprRequests\Models\GdprRequest;
use Rabbybubun\FilamentGdprRequests\Support\CallbackResolver;
use Illuminate\Support\Facades\Schema;
use Rabbybubun\FilamentGdprRequests\Models\GdprConsent;
use Rabbybubun\FilamentGdprRequests\Support\ZipArchiveBuilder;
use RuntimeException;

/**
 * Builds a data export (JSON or ZIP) from the configured callbacks.
 *
 * Each config callback returns one named section:
 *   'export_callbacks' => ['orders' => fn (string $email, $request): array => [...]]
 */
class GdprExporter
{
    /**
     * Collect every configured section for the subject.
     *
     * @return array<string, mixed>
     */
    public function collect(GdprRequest $request): array
    {
        $sections = [];

        foreach ((array) config('filament-gdpr-requests.export_callbacks', []) as $name => $callback) {
            $result = CallbackResolver::resolve($callback)($request->email, $request);
            $sections[(string) $name] = $result instanceof \Illuminate\Contracts\Support\Arrayable
                ? $result->toArray()
                : $result;
        }

        return $sections;
    }

    /**
     * Full export payload, including a manifest.
     *
     * @return array{manifest: array<string, mixed>, data: array<string, mixed>}
     */
    public function payload(GdprRequest $request): array
    {
        return [
            'manifest' => [
                'request_id' => $request->id,
                'type' => $request->type,
                'email' => $request->email,
                'tenant_id' => $request->tenant_id,
                'requested_at' => $request->requested_at?->toIso8601String(),
                'generated_at' => now()->toIso8601String(),
            ],
            'data' => array_merge($this->collect($request), $this->consentSection($request)),
        ];
    }

    public function toJson(GdprRequest $request): string
    {
        $json = json_encode(
            $this->payload($request),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );

        if ($json === false) {
            throw new RuntimeException('Failed to encode GDPR export as JSON: '.json_last_error_msg());
        }

        return $json;
    }

    /**
     * Full data-export archive (ZIP):
     *
     *   README.txt            — what this archive is, in plain language
     *   manifest.json         — request meta + SHA-256 checksum per file
     *   data.json             — every section in one JSON document
     *   sections/<name>.json  — one JSON file per export callback
     *   sections/consents.json— consent-registry history (when present)
     *   files/<name>          — binary/text files from export_file_callbacks
     *
     * Works without ext-zip (pure-PHP ZIP writer fallback).
     * Returns the raw ZIP bytes.
     */
    public function toZip(GdprRequest $request): string
    {
        $payload = $this->payload($request);

        $files = [
            'README.txt' => $this->readme($request, array_keys($payload['data'])),
            'data.json' => $this->encode($payload['data']),
        ];

        foreach ($payload['data'] as $section => $data) {
            $safe = preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) $section);
            $files['sections/'.$safe.'.json'] = $this->encode($data);
        }

        foreach ($this->collectFiles($request) as $name => $contents) {
            $files['files/'.ZipArchiveBuilder::sanitizeName($name)] = $contents;
        }

        $manifest = array_merge($payload['manifest'], [
            'format' => 'zip',
            'sections' => array_keys($payload['data']),
            'files' => array_keys($files),
            'checksums_sha256' => ZipArchiveBuilder::checksums($files),
        ]);
        // Manifest first in the archive, but checksums cover the rest.
        $files = array_merge(['manifest.json' => $this->encode($manifest)], $files);

        return ZipArchiveBuilder::build($files);
    }

    /**
     * Files from config `export_file_callbacks`: each callback returns
     * a map of filename => raw contents (invoices, uploads, ...).
     *
     * @return array<string, string>
     */
    public function collectFiles(GdprRequest $request): array
    {
        $files = [];

        foreach ((array) config('filament-gdpr-requests.export_file_callbacks', []) as $callback) {
            $result = CallbackResolver::resolve($callback)($request->email, $request);
            foreach ((array) $result as $name => $contents) {
                if (is_string($contents)) {
                    $files[(string) $name] = $contents;
                }
            }
        }

        return $files;
    }

    /**
     * Consent-registry history as an export section, when the consent
     * table exists. Empty array (no section) otherwise.
     *
     * @return array<string, mixed>
     */
    protected function consentSection(GdprRequest $request): array
    {
        if (! (bool) config('filament-gdpr-requests.export.include_consents', true)) {
            return [];
        }

        $table = (string) config('filament-gdpr-requests.consent.table', 'gdpr_consents');
        if (! Schema::hasTable($table)) {
            return [];
        }

        $consents = GdprConsent::withoutGlobalScopes()
            ->where('email', $request->email)
            ->when($request->tenant_id !== null, fn ($q) => $q->where('tenant_id', $request->tenant_id))
            ->orderBy('id')
            ->get(['consent_type', 'version', 'status', 'granted_at', 'withdrawn_at', 'proof', 'created_at'])
            ->toArray();

        return $consents === [] ? [] : ['consents' => $consents];
    }

    /** @param list<string> $sections */
    protected function readme(GdprRequest $request, array $sections): string
    {
        $lines = [
            'Your data export',
            '================',
            '',
            'This archive contains the personal data held about '.$request->email.'.',
            'Request #'.$request->id.', generated '.now()->toDayDateTimeString().'.',
            '',
            'Contents:',
            '  manifest.json   — export details and file checksums (SHA-256)',
            '  data.json       — all of your data in one JSON file',
            '  sections/       — the same data, one JSON file per section:',
        ];
        foreach ($sections as $section) {
            $lines[] = '      - '.$section;
        }
        $lines[] = '  files/          — attached files, if any';
        $lines[] = '';
        $lines[] = 'JSON files can be opened with any text editor.';

        return implode("\n", $lines)."\n";
    }

    /**
     * Generate the export in the given (or configured) format.
     *
     * @return array{contents: string, filename: string, mime: string, format: string}
     */
    public function generate(GdprRequest $request, ?string $format = null): array
    {
        $format = strtolower($format ?? (string) config('filament-gdpr-requests.export.format', 'json'));
        $base = 'gdpr-export-'.$request->id.'-'.now()->format('Ymd-His');

        return match ($format) {
            'zip' => [
                'contents' => $this->toZip($request),
                'filename' => $base.'.zip',
                'mime' => 'application/zip',
                'format' => 'zip',
            ],
            default => [
                'contents' => $this->toJson($request),
                'filename' => $base.'.json',
                'mime' => 'application/json',
                'format' => 'json',
            ],
        };
    }

    /**
     * Generate and store the export on the configured disk, record the path
     * on the request, audit it, and mark the request completed.
     *
     * @return array{path: string, filename: string, mime: string, format: string}
     */
    public function store(GdprRequest $request, ?string $format = null, ?string $actor = null, ?array $preGenerated = null): array
    {
        $export = $preGenerated ?? $this->generate($request, $format);
        $disk = config('filament-gdpr-requests.export.disk', 'local');
        $directory = trim((string) config('filament-gdpr-requests.export.directory', 'gdpr-exports'), '/');
        $path = $directory.'/'.$export['filename'];

        if ($disk === null) {
            throw new RuntimeException('No export disk configured (filament-gdpr-requests.export.disk is null).');
        }

        Storage::disk($disk)->put($path, $export['contents']);

        $request->export_path = $path;
        $request->save();
        $request->recordAudit('export_generated', [
            'path' => $path,
            'disk' => $disk,
            'format' => $export['format'],
        ], $actor);

        if ($request->canTransitionTo(GdprRequest::STATUS_COMPLETED)) {
            $request->markCompleted($actor, ['export_path' => $path]);
        }

        return [
            'path' => $path,
            'filename' => $export['filename'],
            'mime' => $export['mime'],
            'format' => $export['format'],
        ];
    }

    private function encode(mixed $data): string
    {
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        if ($json === false) {
            throw new RuntimeException('Failed to encode GDPR export section: '.json_last_error_msg());
        }

        return $json;
    }
}
