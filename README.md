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

Responses use 201 for creation, 204 for deletion, 401 for missing/invalid tokens, 404 for missing tasks, and 422 for validation. This shared-token demo is not multi-user authentication. Production should use scoped identity, rate limits, HTTPS and monitoring. PHPUnit tests are included but could not be executed because PHP/Composer were unavailable.
