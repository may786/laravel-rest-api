<?php
declare(strict_types=1);
namespace App\Maintenance;

use Illuminate\Console\Command;
use RuntimeException;

abstract class ReadOnlyCommand extends Command
{
    protected function report(callable $operation, callable $failed): int
    {
        try {
            $report = $operation();
            $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
            return $failed($report) ? self::FAILURE : self::SUCCESS;
        } catch (RuntimeException $error) {
            $this->error($error->getMessage());
            return self::FAILURE;
        }
    }
}
