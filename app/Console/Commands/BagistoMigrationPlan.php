<?php
declare(strict_types=1);
namespace App\Console\Commands;

use App\Maintenance\CatalogSnapshot;
use App\Maintenance\MigrationPlanner;
use App\Maintenance\ReadOnlyCommand;

final class BagistoMigrationPlan extends ReadOnlyCommand
{
    protected $signature = 'bagisto-maintenance:migration-plan {current : Current catalog snapshot} {incoming : Proposed catalog snapshot}';
    protected $description = 'Rehearse catalog migration by reporting changes without importing or deleting records';

    public function handle(CatalogSnapshot $catalog, MigrationPlanner $planner): int
    {
        return $this->report(
            fn(): array => $planner->compare(
                $catalog->load((string)$this->argument('current')),
                $catalog->load((string)$this->argument('incoming'))
            ),
            fn(array $report): bool => false
        );
    }
}
