<?php
declare(strict_types=1);
namespace App\Console\Commands;

use App\Maintenance\CatalogSnapshot;
use App\Maintenance\ReadOnlyCommand;

final class BagistoCatalogAudit extends ReadOnlyCommand
{
    protected $signature = 'bagisto-maintenance:catalog-audit {snapshot : Local directory with normalized CSV exports} {--strict : Fail when warnings exist}';
    protected $description = 'Audit Bagisto-oriented catalog, stock, category and image exports without modifying data';

    public function handle(CatalogSnapshot $catalog): int
    {
        return $this->report(
            function () use ($catalog): array {
                $snapshot = $catalog->load((string)$this->argument('snapshot'));
                return array_intersect_key($snapshot, array_flip(['counts','errors','warnings']));
            },
            fn(array $report): bool => (bool)$report['errors'] || ($this->option('strict') && (bool)$report['warnings'])
        );
    }
}
