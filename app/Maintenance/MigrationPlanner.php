<?php
declare(strict_types=1);

namespace App\Maintenance;

use RuntimeException;

final class MigrationPlanner
{
    public function compare(array $current, array $incoming): array
    {
        if ($current['errors'] || $incoming['errors']) {
            throw new RuntimeException('Migration blocked: audit both snapshots and resolve errors.');
        }
        return [
            'mode' => 'dry-run-only',
            'products' => $this->diff($current['products'], $incoming['products']),
            'categories' => $this->diff($current['categories'], $incoming['categories']),
            'warning_count' => count($current['warnings']) + count($incoming['warnings']),
        ];
    }

    private function diff(array $current, array $incoming): array
    {
        $result = ['create' => [], 'update' => [], 'unchanged' => [], 'retain_target_only' => []];
        foreach ($incoming as $key => $row) {
            if (!array_key_exists($key, $current)) {
                $result['create'][] = (string) $key;
            } elseif ($row === $current[$key]) {
                $result['unchanged'][] = (string) $key;
            } else {
                $changed = [];
                foreach ($row as $field => $value) {
                    if ($current[$key][$field] !== $value) $changed[] = $field;
                }
                $result['update'][] = ['key' => (string) $key, 'fields' => $changed];
            }
        }
        foreach (array_diff_key($current, $incoming) as $key => $_) $result['retain_target_only'][] = (string) $key;
        return $result;
    }
}
