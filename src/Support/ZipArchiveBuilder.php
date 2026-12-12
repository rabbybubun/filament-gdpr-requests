<?php

namespace Rabbybubun\FilamentGdprRequests\Support;

use RuntimeException;

/**
 * Builds a ZIP archive (bytes) from a map of filename => contents.
 *
 * Uses ext-zip when available; otherwise falls back to a minimal
 * pure-PHP ZIP writer (stored/uncompressed entries, valid ZIP format
 * readable by every unzip tool). That keeps full data-export archives
 * working on shared hosting without the zip extension.
 */
final class ZipArchiveBuilder
{
    /**
     * @param  array<string, string>  $files  filename => raw contents
     */
    public static function build(array $files): string
    {
        $files = self::sanitize($files);

        if ($files === []) {
            throw new RuntimeException('Cannot build an empty GDPR export ZIP.');
        }

        return class_exists(\ZipArchive::class)
            ? self::buildWithExtension($files)
            : self::buildPurePhp($files);
    }

    /**
     * SHA-256 checksum per file, for the export manifest.
     *
     * @param  array<string, string>  $files
     * @return array<string, string>
     */
    public static function checksums(array $files): array
    {
        $checksums = [];
        foreach (self::sanitize($files) as $name => $contents) {
            $checksums[$name] = hash('sha256', $contents);
        }

        return $checksums;
    }

    /** Safe archive path: no traversal, no absolute paths, no duplicates. */
    public static function sanitizeName(string $name): string
    {
        $name = str_replace('\\', '/', $name);
        $parts = array_filter(
            explode('/', $name),
            fn (string $part): bool => $part !== '' && $part !== '.' && $part !== '..'
        );
        $clean = implode('/', array_map(
            fn (string $part): string => preg_replace('/[^A-Za-z0-9._-]+/', '-', $part) ?? 'file',
            $parts
        ));

        return $clean === '' ? 'file.txt' : $clean;
    }

    /**
     * @param  array<string, string>  $files
     * @return array<string, string>
     */
    private static function sanitize(array $files): array
    {
        $clean = [];
        foreach ($files as $name => $contents) {
            $safe = self::sanitizeName((string) $name);
            // De-duplicate colliding names instead of silently overwriting.
            if (isset($clean[$safe])) {
                $info = pathinfo($safe);
                $i = 2;
                do {
                    $candidate = ($info['dirname'] !== '.' ? $info['dirname'].'/' : '')
                        .$info['filename'].'-'.$i
                        .(isset($info['extension']) ? '.'.$info['extension'] : '');
                    $i++;
                } while (isset($clean[$candidate]));
                $safe = $candidate;
            }
            $clean[$safe] = (string) $contents;
        }

        return $clean;
    }

    /** @param array<string, string> $files */
    private static function buildWithExtension(array $files): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'gdpr-export-');
        if ($tmp === false) {
            throw new RuntimeException('Could not create a temporary file for the GDPR export ZIP.');
        }

        try {
            $zip = new \ZipArchive;
            if ($zip->open($tmp, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Could not create GDPR export ZIP.');
            }
            foreach ($files as $name => $contents) {
                $zip->addFromString($name, $contents);
            }
            $zip->close();

            $bytes = file_get_contents($tmp);
            if ($bytes === false) {
                throw new RuntimeException('Could not read GDPR export ZIP.');
            }

            return $bytes;
        } finally {
            @unlink($tmp);
        }
    }

    /**
     * Minimal ZIP writer: local file headers + central directory,
     * stored (uncompressed) entries. Correct CRC-32 and offsets.
     *
     * @param array<string, string> $files
     */
    private static function buildPurePhp(array $files): string
    {
        $local = '';
        $central = '';
        $offset = 0;
        // Fixed DOS timestamp (2026-01-01) keeps archives reproducible.
        $dosTime = 0;
        $dosDate = ((2026 - 1980) << 9) | (1 << 5) | 1;

        foreach ($files as $name => $contents) {
            $crc = crc32($contents);
            $size = strlen($contents);
            $nameLength = strlen($name);

            $header = pack(
                'VvvvvvVVVvv',
                0x04034b50, // local file header signature
                20,         // version needed
                0x0800,     // UTF-8 filename flag
                0,          // method: stored
                $dosTime,
                $dosDate,
                $crc,
                $size,      // compressed size
                $size,      // uncompressed size
                $nameLength,
                0           // extra field length
            ).$name;

            $local .= $header.$contents;

            $central .= pack(
                'VvvvvvvVVVvvvvvVV',
                0x02014b50, // central directory signature
                20,         // version made by
                20,         // version needed
                0x0800,
                0,
                $dosTime,
                $dosDate,
                $crc,
                $size,
                $size,
                $nameLength,
                0,          // extra
                0,          // comment
                0,          // disk number
                0,          // internal attributes
                0,          // external attributes
                $offset
            ).$name;

            $offset += strlen($header) + $size;
        }

        $end = pack(
            'VvvvvVVv',
            0x06054b50,     // end of central directory signature
            0,              // disk number
            0,              // central directory disk
            count($files),
            count($files),
            strlen($central),
            $offset,
            0               // comment length
        );

        return $local.$central.$end;
    }
}
