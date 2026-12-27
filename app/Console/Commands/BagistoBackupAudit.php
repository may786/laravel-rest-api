<?php
declare(strict_types=1);
namespace App\Console\Commands;

use App\Maintenance\BackupAudit;
use App\Maintenance\ReadOnlyCommand;
use RuntimeException;

final class BagistoBackupAudit extends ReadOnlyCommand
{
    protected $signature = 'bagisto-maintenance:backup-audit {file : Local backup file} {sha256 : Independently recorded expected SHA-256} {--max-age-hours=24 : Maximum allowed backup age}';
    protected $description = 'Verify backup file checksum and freshness; does not restore or modify backups';

    public function handle(BackupAudit $backup): int
    {
        return $this->report(
            function () use ($backup): array {
                $age = (string)$this->option('max-age-hours');
                if (!ctype_digit($age) || strlen($age) > 4) throw new RuntimeException('Invalid maximum age.');
                return $backup->verify((string)$this->argument('file'), (string)$this->argument('sha256'), (int)$age);
            },
            fn(array $report): bool => !$report['passed']
        );
    }
}
