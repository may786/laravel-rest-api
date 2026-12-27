# TaskFlow REST API

Laravel 12 JSON task service demonstrating resource routes, bearer-token middleware, validation, filtering, pagination and persistence. Original AI-assisted portfolio starter.

## Local setup
PHP 8.2+, Composer, PDO SQLite.
```sh
composer install
cp .env.example .env
touch database/database.sqlite
php artisan key:generate
php artisan migrate
php artisan serve
composer test
```
Set API_TOKEN in the local .env to a private random value before using any endpoint. Do not commit it. On Windows copy the env file and create the empty SQLite file manually.

### Example
```sh
curl -H "Authorization: Bearer YOUR_LOCAL_TOKEN" -H "Accept: application/json" -H "Content-Type: application/json" -d '{"title":"Review API","status":"todo"}' http://127.0.0.1:8000/api/tasks
```
| Method | Endpoint | Purpose |
| --- | --- | --- |
| GET | /api/tasks?status=done&per_page=20 | Filtered list |
| POST | /api/tasks | Create |
| GET | /api/tasks/{id} | Read |
| PATCH | /api/tasks/{id} | Partial update |
| DELETE | /api/tasks/{id} | Delete |

Responses use 201 for creation, 204 for deletion, 401 for missing/invalid tokens, 404 for missing tasks, and 422 for validation. This shared-token demo is not multi-user authentication. Production should use scoped identity, rate limits, HTTPS and monitoring. PHPUnit tests run in the GitHub Actions workflow; see the latest result in Actions.

## Continuous integration

[![CI](https://github.com/may786/laravel-rest-api/actions/workflows/ci.yml/badge.svg)](https://github.com/may786/laravel-rest-api/actions/workflows/ci.yml)

The GitHub Actions workflow is configured for pushes, pull requests and manual runs. To reproduce the automated verification locally after satisfying the setup prerequisites:

```sh
composer test
```

A configured workflow is not evidence that a run succeeded; check the Actions tab for the latest result. This repository is a portfolio demonstration, not a production deployment.

## Bagisto / Laravel e-commerce maintenance projects

[Maintenance toolkit, synthetic fixtures, and operational runbook](maintenance/bagisto/README.md): four original Laravel Artisan tools for catalog integrity, migration rehearsal, local media validation, and backup checks. Includes 14 regression/integration tests. These tools operate on normalized CSV snapshots, not Bagisto's live database, and make no changes to storefronts or backups.

```sh
php artisan bagisto-maintenance:catalog-audit maintenance/bagisto/fixtures/current --strict
php artisan bagisto-maintenance:migration-plan maintenance/bagisto/fixtures/current maintenance/bagisto/fixtures/incoming
composer test
```

## Versioned inventory REST API

[Inventory API v1 documentation](docs/inventory-api.md) and [OpenAPI 3.0 contract](docs/inventory-openapi.json): seven original endpoints for product creation, filtering, details, metadata updates, soft archival, and an atomic stock movement ledger. Includes optimistic version checks, nonnegative stock validation and six dedicated feature test methods. The module uses an independent synthetic product catalog, not a live Bagisto database.
