<?php

namespace Rabbybubun\FilamentGdprRequests\Services;

use Illuminate\Support\Facades\Storage;
use Rabbybubun\FilamentGdprRequests\Models\GdprRequest;
use Rabbybubun\FilamentGdprRequests\Support\CallbackResolver;
use RuntimeException;
use ZipArchive;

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
            'data' => $this->collect($request),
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
     * ZIP with manifest.json plus one JSON file per section.
     * Returns the raw ZIP bytes.
     */
    public function toZip(GdprRequest $request): string
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('The zip PHP extension is required for ZIP exports.');
        }

        $payload = $this->payload($request);
        $tmp = tempnam(sys_get_temp_dir(), 'gdpr-export-');

        try {
            $zip = new ZipArchive;

            if ($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Could not create GDPR export ZIP.');
            }

            $zip->addFromString('manifest.json', $this->encode($payload['manifest']));

            foreach ($payload['data'] as $section => $data) {
                $safe = preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) $section);
                $zip->addFromString($safe.'.json', $this->encode($data));
            }

            $zip->close();

            $contents = file_get_contents($tmp);

            if ($contents === false) {
                throw new RuntimeException('Could not read GDPR export ZIP.');
            }

            return $contents;
        } finally {
            @unlink($tmp);
        }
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
