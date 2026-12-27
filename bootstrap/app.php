<?php
use Illuminate\Foundation\Application;
return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(api: __DIR__.'/../routes/api.php', health: '/health')
    ->withCommands([
        App\Console\Commands\BagistoCatalogAudit::class,
        App\Console\Commands\BagistoMigrationPlan::class,
        App\Console\Commands\BagistoMediaAudit::class,
        App\Console\Commands\BagistoBackupAudit::class,
    ])
    ->withMiddleware(fn($middleware) => null)
    ->withExceptions(fn($exceptions) => null)
    ->create();
