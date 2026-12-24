<?php

namespace App\Support;

use Illuminate\Support\Facades\File;

final class BackupSnapshotManifest
{
    /** @return array<string, int>|null */
    public static function read(string $path): ?array
    {
        if (! File::isFile($path)) {
            return null;
        }
        $manifest = json_decode(File::get($path), true);
        $tables = $manifest['tables'] ?? null;
        if (($manifest['format'] ?? null) !== 'riwaj-grand-row-counts-v1' || ! is_array($tables) || $tables === []) {
            return null;
        }
        foreach ($tables as $name => $count) {
            if (! is_string($name) || ! preg_match('/^[A-Za-z0-9_]+$/D', $name) || ! is_int($count) || $count < 0) {
                return null;
            }
        }
        if (($manifest['table_count'] ?? null) !== count($tables) || ($manifest['total_rows'] ?? null) !== array_sum($tables)) {
            return null;
        }

        return $tables;
    }
}
