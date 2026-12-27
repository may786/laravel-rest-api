<?php
declare(strict_types=1);

namespace App\Maintenance;

use RuntimeException;

final class CatalogSnapshot
{
    private const TABLES = [
        'products' => ['sku','name','active','price_cents'],
        'categories' => ['code','name','parent'],
        'links' => ['sku','category'],
        'inventory' => ['sku','source','quantity'],
        'images' => ['sku','path','primary'],
    ];

    /** Bounded, normalized, synthetic export format; never queries or writes a database. */
    public function load(string $directory): array
    {
        $tables = [];
        foreach (self::TABLES as $table => $header) {
            $tables[$table] = $this->read($directory.'/'.$table.'.csv', $header);
        }
        $errors = [];
        $warnings = [];
        $issue = static function (array &$list, string $code, string $key): void {
            $list[] = ['code' => $code, 'key' => $key];
        };
        $products = $categories = $links = $inventory = $images = [];
        foreach ($tables['products'] as $row) {
            $sku = $this->identifier($row['sku']);
            if ($sku === null || $row['name'] === '' || strlen($row['name']) > 200 ||
                !in_array($row['active'], ['0','1'], true) || !$this->nonnegative($row['price_cents'])) {
                $issue($errors, 'INVALID_PRODUCT', $sku ?? '(invalid SKU)');
                continue;
            }
            if (isset($products[$sku])) {
                $issue($errors, 'DUPLICATE_SKU', $sku);
                continue;
            }
            $products[$sku] = ['name' => $row['name'], 'active' => (int) $row['active'], 'price_cents' => (int) $row['price_cents']];
        }
        foreach ($tables['categories'] as $row) {
            $code = $this->identifier($row['code']);
            $parent = $row['parent'] === '' ? '' : $this->identifier($row['parent']);
            if ($code === null || $parent === null || $row['name'] === '' || strlen($row['name']) > 200) {
                $issue($errors, 'INVALID_CATEGORY', $code ?? '(invalid category)');
                continue;
            }
            if (isset($categories[$code])) {
                $issue($errors, 'DUPLICATE_CATEGORY', $code);
                continue;
            }
            $categories[$code] = ['name' => $row['name'], 'parent' => $parent];
        }
        $done = [];
        foreach ($categories as $code => $category) {
            if ($category['parent'] !== '' && !isset($categories[$category['parent']])) {
                $issue($errors, 'ORPHAN_CATEGORY_PARENT', (string) $code);
            }
            $trail = [];
            $cursor = $code;
            while ($cursor !== '' && isset($categories[$cursor]) && !isset($done[$cursor])) {
                if (isset($trail[$cursor])) {
                    $issue($errors, 'CATEGORY_CYCLE', (string) $cursor);
                    break;
                }
                $trail[$cursor] = true;
                $cursor = $categories[$cursor]['parent'];
            }
            foreach ($trail as $visited => $_) $done[$visited] = true;
        }
        foreach ($tables['links'] as $row) {
            $sku = $this->identifier($row['sku']);
            $category = $this->identifier($row['category']);
            if ($sku === null || $category === null || !isset($products[$sku], $categories[$category])) {
                $issue($errors, 'ORPHAN_PRODUCT_CATEGORY', $sku ?? '(invalid SKU)');
                continue;
            }
            if (isset($links[$sku][$category])) {
                $issue($errors, 'DUPLICATE_PRODUCT_CATEGORY', $sku.':'.$category);
                continue;
            }
            $links[$sku][$category] = true;
        }
        foreach ($tables['inventory'] as $row) {
            $sku = $this->identifier($row['sku']);
            $source = $this->identifier($row['source']);
            if ($sku === null || $source === null || !isset($products[$sku]) || !$this->nonnegative($row['quantity'])) {
                $issue($errors, 'INVALID_INVENTORY', $sku ?? '(invalid SKU)');
                continue;
            }
            if (isset($inventory[$sku][$source])) {
                $issue($errors, 'DUPLICATE_INVENTORY_SOURCE', $sku.':'.$source);
                continue;
            }
            $inventory[$sku][$source] = (int) $row['quantity'];
        }
        foreach ($tables['images'] as $row) {
            $sku = $this->identifier($row['sku']);
            if ($sku === null || !isset($products[$sku]) || !self::safeImagePath($row['path']) ||
                !in_array($row['primary'], ['0','1'], true)) {
                $issue($errors, 'INVALID_IMAGE_REFERENCE', $sku ?? '(invalid SKU)');
                continue;
            }
            if (isset($images[$sku][$row['path']])) {
                $issue($errors, 'DUPLICATE_IMAGE_REFERENCE', $sku);
                continue;
            }
            $images[$sku][$row['path']] = (int) $row['primary'];
        }
        foreach ($products as $sku => &$product) {
            $product['categories'] = array_map('strval', array_keys($links[$sku] ?? []));
            sort($product['categories'], SORT_STRING);
            $product['inventory'] = $inventory[$sku] ?? [];
            ksort($product['inventory'], SORT_STRING);
            $product['images'] = $images[$sku] ?? [];
            ksort($product['images'], SORT_STRING);
            if (array_sum($product['images']) > 1) $issue($errors, 'MULTIPLE_PRIMARY_IMAGES', (string) $sku);
            if ($product['active'] === 1) {
                if (!$product['categories']) $issue($warnings, 'ACTIVE_WITHOUT_CATEGORY', (string) $sku);
                if (!$product['inventory'] || array_sum($product['inventory']) === 0) $issue($warnings, 'ACTIVE_WITHOUT_STOCK', (string) $sku);
                if (array_sum($product['images']) === 0) $issue($warnings, 'ACTIVE_WITHOUT_PRIMARY_IMAGE', (string) $sku);
            }
        }
        unset($product);
        ksort($products, SORT_STRING);
        ksort($categories, SORT_STRING);
        return [
            'counts' => array_map('count', $tables),
            'errors' => $errors, 'warnings' => $warnings,
            'products' => $products, 'categories' => $categories,
        ];
    }

    public static function safeImagePath(string $path): bool
    {
        if ($path === '' || strlen($path) > 240 ||
            !preg_match('~^[a-zA-Z0-9_-][a-zA-Z0-9_./-]*\.(?:jpe?g|png|webp|gif)$~iD', $path)) return false;
        foreach (explode('/', $path) as $part) {
            if ($part === '' || $part === '.' || $part === '..') return false;
        }
        return true;
    }

    private function identifier(string $value): ?string
    {
        return preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{0,63}$/D', $value) ? strtoupper($value) : null;
    }

    private function nonnegative(string $value): bool
    {
        return preg_match('/^(0|[1-9][0-9]{0,8})$/D', $value) === 1;
    }

    private function read(string $path, array $header): array
    {
        // 4 MiB and 10,000 rows per file keep the demo bounded.
        if (!is_file($path) || !is_readable($path) || filesize($path) > 4 * 1024 * 1024) {
            throw new RuntimeException('Missing, unreadable, or oversized CSV: '.basename($path));
        }
        $data = file_get_contents($path, false, null, 0, 4 * 1024 * 1024 + 1);
        if ($data === false || strlen($data) > 4 * 1024 * 1024 || str_contains($data, "\0") || !preg_match('//u', $data)) {
            throw new RuntimeException('Invalid CSV encoding or size: '.basename($path));
        }
        if (str_starts_with($data, "\xEF\xBB\xBF")) $data = substr($data, 3);
        $handle = fopen('php://temp', 'w+b');
        if ($handle === false) throw new RuntimeException('Unable to open temporary stream.');
        try {
            fwrite($handle, $data);
            rewind($handle);
            if (fgetcsv($handle, 0, ',', '"', '') !== $header) {
                throw new RuntimeException('Unexpected CSV header: '.basename($path));
            }
            $rows = [];
            while (($line = fgetcsv($handle, 0, ',', '"', '')) !== false) {
                if ($line === [null]) continue;
                if (count($line) !== count($header) || count($rows) >= 10000) {
                    throw new RuntimeException('Malformed or oversized CSV: '.basename($path));
                }
                $rows[] = array_combine($header, array_map(static fn($v) => trim((string) $v), $line));
            }
            return $rows;
        } finally {
            fclose($handle);
        }
    }
}
