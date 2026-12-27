<?php
declare(strict_types=1);
namespace App\Console\Commands;

use App\Maintenance\CatalogSnapshot;
use App\Maintenance\MediaAudit;
use App\Maintenance\ReadOnlyCommand;

final class BagistoMediaAudit extends ReadOnlyCommand
{
    protected $signature = 'bagisto-maintenance:media-audit {snapshot : Catalog snapshot} {media-root : Local media directory}';
    protected $description = 'Check catalog image references for missing, empty or unsafe local paths';

    public function handle(CatalogSnapshot $catalog, MediaAudit $media): int
    {
        return $this->report(
            fn(): array => $media->inspect(
                $catalog->load((string)$this->argument('snapshot')),
                (string)$this->argument('media-root')
            ),
            fn(array $report): bool => (bool)$report['findings']
        );
    }
}
