# Bagisto / Laravel maintenance toolkit

Four original, AI-assisted maintenance demonstrations for a PHP / Laravel e-commerce portfolio. They're exercised through real Laravel Artisan commands and use synthetic catalog exports. They are **not** Bagisto core, a production plugin, or a direct Bagisto database migration. No database writes, remote HTTP requests, files changed, or automatic repairs are performed by these commands.

## Projects

| Project | Command | Engineering focus |
| --- | --- | --- |
| Catalog integrity auditor | `bagisto-maintenance:catalog-audit` | Duplicate SKUs, missing category relationships, category cycles, inventory validation, primary-image checks |
| Migration rehearsal | `bagisto-maintenance:migration-plan` | Create/update/unchanged classifications, retained target-only records, migration blocked on invalid input |
| Media integrity auditor | `bagisto-maintenance:media-audit` | Missing/empty files, safe relative image references, real-path containment, duplicate path caching |
| Backup verification | `bagisto-maintenance:backup-audit` | SHA-256 verification, file freshness, nonempty backups, explicit failure codes |

## Run locally

From the repository root (PHP 8.2+, Composer; Laravel 12):

```sh
composer install
php artisan list bagisto-maintenance
php artisan bagisto-maintenance:catalog-audit maintenance/bagisto/fixtures/current --strict
php artisan bagisto-maintenance:catalog-audit maintenance/bagisto/fixtures/broken
php artisan bagisto-maintenance:migration-plan maintenance/bagisto/fixtures/current maintenance/bagisto/fixtures/incoming
composer test
```

The deliberately broken fixture should return exit code 1. The clean fixture and dry run should return 0. Reports are JSON on normal completion; input errors are written as human-readable command errors. Never treat a warning-free report as proof that the storefront works.

### Media check

```sh
php artisan bagisto-maintenance:media-audit maintenance/bagisto/fixtures/current /path/to/local/media
```

Use an authorized staging media directory; files referenced by the sample are fictional. This command checks existence, readability, nonzero size and containment, not whether an image decodes correctly.

### Backup check

```sh
php artisan bagisto-maintenance:backup-audit /path/to/backup.sql EXPECTED_SHA256 --max-age-hours=24
```

Replace EXPECTED_SHA256 with the 64-character hexadecimal digest recorded independently when the backup was created. Matching bytes and a recent file modification timestamp do not prove backup completeness or recoverability; verify restore procedures in an isolated environment.

## Normalized CSV contract

Each snapshot contains the following files, with exactly the indicated column order and UTF-8 text (optional BOM). Each file is bounded to 4 MiB and 10,000 rows. Identifiers are compared case-insensitively in this demo, with ASCII alphanumeric characters, hyphens, and underscores only. Prices and stock quantities are nonnegative integers up to 999,999,999.

| File | CSV header |
| --- | --- |
| products.csv | sku,name,active,price_cents |
| categories.csv | code,name,parent |
| links.csv | sku,category |
| inventory.csv | sku,source,quantity |
| images.csv | sku,path,primary |

Use `0` or `1` for active and primary; blank parent denotes a root. Price values are integer minor units for one agreed currency. Relative image paths use allowed extensions (JPG/JPEG, PNG, WebP, GIF); absolute paths, URLs, dot segments and path escapes are rejected.

For Bagisto, adapt exports from the **installed version and authorized staging database** to this normalized contract using stable SKU/category/source identifiers. Inspect localized attribute values, channel assignments, parent/variant relationships and the active inventory source in that installation; do not assume its schema or attribute layout. This sample does not implement EAV resolution, category/channel associations, variant migration, or Bagisto index rebuilding. It also does not import files to object storage.

## Migration rehearsal policy

1. Audit a snapshot of the destination and the proposed source.
2. Resolve hard errors before producing a migration plan; review warnings explicitly.
3. Read create/update/unchanged and retain-target-only counts and keys, including changed fields.
4. Back up the staging destination and test restoration.
5. Design an actual importer using the installed store's own services or supported import mechanism; never blindly copy rows into Bagisto tables.
6. Rehearse import, reconcile counts and representative catalog records, inspect the storefront by channel/locale, and record rollback criteria before production approval.

Target-only products and categories are retained, never deleted. The plan compares product attributes, linked categories, inventory sources and image references; it also compares category names and parents. No execute flag exists.

```mermaid
flowchart LR
    A[Normalized CSV exports] --> B[Catalog snapshot validation]
    B --> C{Hard errors?}
    C -->|Yes| D[Stop and report]
    C -->|No| E[Dry-run change plan]
    B --> F[Local media checks]
    G[Backup and expected digest] --> H[Checksum and freshness report]
    E --> I[Manual staging review]
```

## Maintenance runbook: products exist but storefront is empty

- Establish scope: channel, locale, category and product type; confirm product status and expected inventory availability.
- Compare normalized exports for missing category links, orphan references and duplicate SKU keys.
- Inspect the actual store's channel/locale mapping and flat/search/index status. Confirm which commands exist with `php artisan list`. In versions exposing `indexer:index`, inspect its help and assess maintenance impact before rebuilding indexes in staging.
- If imagery is missing, run the media audit against a staging media copy, then inspect actual filesystem disk/URL configuration. Check decoded assets separately.
- Verify deployment configuration, file permissions, configured scheduler/queue workers and recent logs. Do not upload secrets or customer records.
- Capture backups, test the restoration process, apply changes in staging, run smoke tests and compare representative storefront products.
- Escalate any production repair, destructive command, data migration or restart for review and rollback planning.

The commands are tested in the Laravel application in this repository. Integration with a particular Bagisto installation still needs version-specific adaptation and staging verification.

## Source locations and verification

- `app/Maintenance`: catalog parser, audit, planning and backup services
- `app/Console/Commands`: Laravel Artisan command adapters
- `tests/Feature/BagistoMaintenanceTest.php`: 14 regression and command integration tests
- `maintenance/bagisto/fixtures`: entirely fictional snapshots; no client data

Run `composer test` or check this repository's GitHub Actions workflow.
