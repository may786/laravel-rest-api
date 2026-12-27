<?php
declare(strict_types=1);

namespace App\Maintenance;

use RuntimeException;

final class MediaAudit
{
    public function inspect(array $snapshot, string $directory): array
    {
        $root = realpath($directory);
        if ($root === false || !is_dir($root) || !is_readable($root)) {
            throw new RuntimeException('Media root must be a readable local directory.');
        }
        if ($snapshot['errors']) throw new RuntimeException('Resolve catalog errors before auditing media.');
        $prefix = rtrim($root, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;
        $cache = $findings = [];
        $checked = 0;
        foreach ($snapshot['products'] as $sku => $product) {
            foreach ($product['images'] as $path => $_) {
                $checked++;
                if (!array_key_exists($path, $cache)) {
                    $candidate = CatalogSnapshot::safeImagePath($path)
                        ? realpath($prefix.str_replace('/', DIRECTORY_SEPARATOR, $path))
                        : false;
                    if ($candidate === false) {
                        $cache[$path] = 'MISSING_MEDIA';
                    } elseif (!str_starts_with($candidate, $prefix)) {
                        $cache[$path] = 'OUTSIDE_MEDIA_ROOT';
                    } elseif (!is_file($candidate) || !is_readable($candidate) || filesize($candidate) === 0) {
                        $cache[$path] = 'UNREADABLE_OR_EMPTY_MEDIA';
                    } else {
                        $cache[$path] = null;
                    }
                }
                if ($cache[$path] !== null) $findings[] = ['sku' => (string)$sku, 'path' => $path, 'code' => $cache[$path]];
            }
        }
        return ['checked_references' => $checked, 'unique_paths' => count($cache), 'findings' => $findings];
    }
}
