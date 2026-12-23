<?php

namespace App\Support;

use Illuminate\Support\Facades\File;
use RuntimeException;

final class DatabaseBackupSet
{
    public static function isPayload(string $path): bool
    {
        return ! is_link($path) && File::isFile($path)
            && ! str_starts_with(basename($path), 'dr_temp_')
            && (str_ends_with($path, '.sql') || str_ends_with($path, '.sql.enc'));
    }

    public static function isManagedPayload(string $path): bool
    {
        // Recognize both legacy timestamps and current random-suffixed dumps.
        return self::isPayload($path)
            && preg_match('/^backup_[A-Za-z0-9._-]+_\d{4}-\d{2}-\d{2}_\d{2}-\d{2}-\d{2}(?:_[a-f0-9]{8})?\.sql(?:\.enc)?$/D', basename($path)) === 1;
    }

    public static function checksumMatches(string $path): bool
    {
        $sidecar = $path.'.sha256';
        if (is_link($sidecar) || ! File::isFile($sidecar)) {
            return false;
        }
        $expected = preg_split('/\s+/', trim(File::get($sidecar)))[0] ?? '';
        $actual = hash_file('sha256', $path);

        return preg_match('/^[a-f0-9]{64}$/Di', $expected) === 1
            && is_string($actual) && hash_equals(strtolower($expected), $actual);
    }

    /** @return array<string, int>|null */
    public static function rowCounts(string $path): ?array
    {
        $sidecar = $path.'.rows.json';
        if (is_link($sidecar) || ! File::isFile($sidecar)) {
            return null;
        }
        $manifest = json_decode(File::get($sidecar), true);
        $rows = $manifest['tables'] ?? null;
        if (($manifest['format'] ?? null) !== 'riwaj-grand-row-counts-v1'
            || ! is_array($rows) || $rows === []
            || ($manifest['table_count'] ?? null) !== count($rows)
            || ! in_array($manifest['connection'] ?? null, ['mysql', 'sqlite'], true)) {
            return null;
        }
        foreach ($rows as $table => $count) {
            if (! preg_match('/^[A-Za-z0-9_]+$/D', (string) $table) || ! is_int($count) || $count < 0) {
                return null;
            }
        }

        return ($manifest['total_rows'] ?? null) === array_sum($rows) ? $rows : null;
    }

    public static function encryptionKey(?string $explicit = null): string
    {
        $key = $explicit ?? config('backup.encryption_key') ?? config('app.key');
        if (! is_string($key) || trim($key) === '') {
            throw new RuntimeException('No backup encryption key configured.');
        }

        return $key;
    }
}
