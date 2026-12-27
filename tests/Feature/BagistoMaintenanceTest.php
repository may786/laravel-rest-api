<?php
declare(strict_types=1);

namespace Tests\Feature;

use App\Maintenance\BackupAudit;
use App\Maintenance\CatalogSnapshot;
use App\Maintenance\MediaAudit;
use App\Maintenance\MigrationPlanner;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Tests\TestCase;

final class BagistoMaintenanceTest extends TestCase
{
    private array $scratchDirs = [];

    private function fixture(string $name): string
    {
        return base_path('maintenance/bagisto/fixtures/'.$name);
    }

    private function scratch(): string
    {
        $path = sys_get_temp_dir().'/bagisto-maintenance-'.bin2hex(random_bytes(8));
        mkdir($path, 0700);
        $this->scratchDirs[] = $path;
        return $path;
    }

    protected function tearDown(): void
    {
        foreach ($this->scratchDirs as $path) File::deleteDirectory($path);
        parent::tearDown();
    }

    public function test_clean_fixture_passes_and_counts_are_correct(): void
    {
        $snapshot = (new CatalogSnapshot)->load($this->fixture('current'));
        $this->assertSame([], $snapshot['errors']);
        $this->assertSame([], $snapshot['warnings']);
        $this->assertSame(3, $snapshot['counts']['products']);
        $this->assertSame(['RUGS'], $snapshot['products']['RUG-01']['categories']);
        $this->assertSame(['MAIN' => 5], $snapshot['products']['RUG-01']['inventory']);
    }

    public function test_audit_detects_duplicate_orphans_cycles_inventory_and_path_issues(): void
    {
        $snapshot = (new CatalogSnapshot)->load($this->fixture('broken'));
        $codes = array_column($snapshot['errors'], 'code');
        foreach (['DUPLICATE_SKU','INVALID_PRODUCT','CATEGORY_CYCLE','ORPHAN_CATEGORY_PARENT','ORPHAN_PRODUCT_CATEGORY','DUPLICATE_INVENTORY_SOURCE','INVALID_INVENTORY','INVALID_IMAGE_REFERENCE','MULTIPLE_PRIMARY_IMAGES'] as $code) {
            $this->assertContains($code, $codes);
        }
        $this->assertContains('ACTIVE_WITHOUT_CATEGORY', array_column($snapshot['warnings'], 'code'));
        $this->assertContains('ACTIVE_WITHOUT_STOCK', array_column($snapshot['warnings'], 'code'));
    }

    public function test_csv_schema_mismatch_fails_closed(): void
    {
        $dir = $this->scratch();
        File::copyDirectory($this->fixture('current'), $dir);
        file_put_contents($dir.'/products.csv', "wrong,header\n");
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Unexpected CSV header');
        (new CatalogSnapshot)->load($dir);
    }

    public function test_csv_width_mismatch_fails_closed(): void
    {
        $dir = $this->scratch();
        File::copyDirectory($this->fixture('current'), $dir);
        file_put_contents($dir.'/products.csv', "sku,name,active,price_cents\nBAD,missing\n");
        $this->expectExceptionMessage('Malformed or oversized CSV');
        (new CatalogSnapshot)->load($dir);
    }

    public function test_plan_reports_changes_and_preserves_target_only_products(): void
    {
        $catalog = new CatalogSnapshot;
        $result = (new MigrationPlanner)->compare($catalog->load($this->fixture('current')), $catalog->load($this->fixture('incoming')));
        $this->assertSame('dry-run-only', $result['mode']);
        $this->assertSame(['RUG-04'], $result['products']['create']);
        $this->assertSame(['RUG-02'], $result['products']['unchanged']);
        $this->assertSame(['RUG-03'], $result['products']['retain_target_only']);
        $this->assertSame([['key'=>'RUG-01','fields'=>['price_cents','inventory']]], $result['products']['update']);
        $this->assertSame(['NEW'], $result['categories']['create']);
        $this->assertSame([['key'=>'RUGS','fields'=>['name']]], $result['categories']['update']);
        $this->assertSame('Woven rug, blue', $catalog->load($this->fixture('incoming'))['products']['RUG-04']['name']);
    }

    public function test_migration_plan_blocks_invalid_snapshot(): void
    {
        $catalog = new CatalogSnapshot;
        $this->expectExceptionMessage('Migration blocked');
        (new MigrationPlanner)->compare($catalog->load($this->fixture('current')), $catalog->load($this->fixture('broken')));
    }

    public function test_media_detects_missing_and_empty_paths_without_changing_files(): void
    {
        $dir = $this->scratch();
        mkdir($dir.'/rugs');
        file_put_contents($dir.'/rugs/one.jpg', 'nonempty demo media');
        $catalog = (new CatalogSnapshot)->load($this->fixture('current'));
        $result = (new MediaAudit)->inspect($catalog, $dir);
        $this->assertSame(2, $result['checked_references']);
        $this->assertSame([['sku'=>'RUG-02','path'=>'rugs/two.jpg','code'=>'MISSING_MEDIA']], $result['findings']);
        touch($dir.'/rugs/two.jpg');
        $result = (new MediaAudit)->inspect($catalog, $dir);
        $this->assertSame('UNREADABLE_OR_EMPTY_MEDIA', $result['findings'][0]['code']);
        $this->assertSame('nonempty demo media', file_get_contents($dir.'/rugs/one.jpg'));
    }

    public function test_media_refuses_traversal_and_symlink_escape(): void
    {
        foreach (['../secret.jpg','rugs/../secret.jpg','/rugs/a.jpg','https://example.test/a.jpg','rugs//a.jpg'] as $path) {
            $this->assertFalse(CatalogSnapshot::safeImagePath($path));
        }
        $root = $this->scratch();
        $outside = $this->scratch();
        mkdir($root.'/rugs');
        file_put_contents($outside.'/private.jpg', 'synthetic');
        if (!@symlink($outside.'/private.jpg', $root.'/rugs/one.jpg')) $this->markTestSkipped('Symlinks unavailable');
        $catalog = (new CatalogSnapshot)->load($this->fixture('current'));
        $result = (new MediaAudit)->inspect($catalog, $root);
        $this->assertSame('OUTSIDE_MEDIA_ROOT', $result['findings'][0]['code']);
    }

    public function test_backup_audit_detects_checksum_mismatch_and_stale_backup(): void
    {
        $file = $this->scratch().'/demo.sql';
        file_put_contents($file, 'synthetic backup data');
        $now = time();
        touch($file, $now - 60);
        $hash = hash_file('sha256', $file);
        $audit = new BackupAudit;
        $this->assertTrue($audit->verify($file, $hash, 24, $now)['passed']);
        $this->assertFalse($audit->verify($file, str_repeat('0',64), 24, $now)['checksum_matches']);
        touch($file, $now - 25*3600);
        $this->assertFalse($audit->verify($file, $hash, 24, $now)['fresh']);
        $this->assertFalse($audit->verify($file, $hash, 24, $now)['passed']);
        $this->assertSame('synthetic backup data', file_get_contents($file));
    }

    public function test_backup_empty_file_does_not_pass_even_with_matching_digest(): void
    {
        $file = $this->scratch().'/empty.sql';
        touch($file);
        $this->assertFalse((new BackupAudit)->verify($file, hash_file('sha256', $file), 24)['passed']);
    }

    public function test_catalog_artisan_command_exit_status_and_json(): void
    {
        $this->assertSame(0, Artisan::call('bagisto-maintenance:catalog-audit', ['snapshot'=>$this->fixture('current')]));
        $report = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(3, $report['counts']['products']);
        $this->assertSame(1, Artisan::call('bagisto-maintenance:catalog-audit', ['snapshot'=>$this->fixture('broken')]));
    }

    public function test_strict_catalog_flag_treats_warnings_as_failure(): void
    {
        $dir = $this->scratch();
        File::copyDirectory($this->fixture('current'), $dir);
        file_put_contents($dir.'/inventory.csv', "sku,source,quantity\nRUG-01,MAIN,0\nRUG-02,MAIN,3\n");
        $this->assertSame(0, Artisan::call('bagisto-maintenance:catalog-audit', ['snapshot'=>$dir]));
        $this->assertSame(1, Artisan::call('bagisto-maintenance:catalog-audit', ['snapshot'=>$dir,'--strict'=>true]));
    }

    public function test_migration_artisan_command_is_read_only(): void
    {
        $dir = $this->scratch();
        File::copyDirectory($this->fixture('current'), $dir);
        $before = hash_file('sha256', $dir.'/products.csv');
        $this->assertSame(0, Artisan::call('bagisto-maintenance:migration-plan', ['current'=>$dir,'incoming'=>$this->fixture('incoming')]));
        $report = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(['RUG-04'], $report['products']['create']);
        $this->assertSame($before, hash_file('sha256',$dir.'/products.csv'));
    }

    public function test_media_and_backup_artisan_exit_codes(): void
    {
        $root = $this->scratch();
        mkdir($root.'/rugs');
        $this->assertSame(1, Artisan::call('bagisto-maintenance:media-audit', ['snapshot'=>$this->fixture('current'),'media-root'=>$root]));
        file_put_contents($root.'/rugs/one.jpg', 'example');
        file_put_contents($root.'/rugs/two.jpg', 'example');
        $this->assertSame(0, Artisan::call('bagisto-maintenance:media-audit', ['snapshot'=>$this->fixture('current'),'media-root'=>$root]));
        $file = $root.'/backup.sql';
        file_put_contents($file, 'synthetic');
        $this->assertSame(0, Artisan::call('bagisto-maintenance:backup-audit', ['file'=>$file,'sha256'=>hash_file('sha256',$file)]));
        $this->assertSame(1, Artisan::call('bagisto-maintenance:backup-audit', ['file'=>$file,'sha256'=>str_repeat('0',64)]));
    }
}
