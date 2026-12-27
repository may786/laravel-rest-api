<?php
declare(strict_types=1);

namespace App\Maintenance;

use RuntimeException;

final class BackupAudit
{
    /** Verify an explicitly supplied local backup against an independently stored SHA-256. */
    public function verify(string $path, string $expected, int $maxAgeHours, ?int $now = null): array
    {
        if (!preg_match('/^[a-fA-F0-9]{64}$/D', $expected) || $maxAgeHours < 1 || $maxAgeHours > 8760) {
            throw new RuntimeException('Provide a SHA-256 digest and age limit between 1 and 8760 hours.');
        }
        clearstatcache(true, $path);
        if (!is_file($path) || !is_readable($path)) throw new RuntimeException('Backup file is not readable.');
        $size = filesize($path);
        $mtime = filemtime($path);
        $actual = hash_file('sha256', $path);
        clearstatcache(true, $path);
        if ($size === false || $mtime === false || $actual === false || filesize($path) !== $size || filemtime($path) !== $mtime) {
            throw new RuntimeException('Backup could not be verified or changed during hashing.');
        }
        $age = ($now ?? time()) - $mtime;
        $fresh = $age >= 0 && $age <= $maxAgeHours * 3600;
        $match = hash_equals(strtolower($expected), $actual);
        return ['size_bytes' => $size, 'age_seconds' => $age, 'checksum_matches' => $match, 'fresh' => $fresh,
            'passed' => $size > 0 && $fresh && $match];
    }
}
