# Inventory REST API — v1

This original Laravel 12 module uses the same local bearer-token middleware as TaskFlow. It stores an independent synthetic product catalog and movement ledger; it does **not** alter a live Bagisto database.

## Endpoints

| Method | Route | Purpose |
| --- | --- | --- |
| GET | /api/v1/products | Filter and paginate active or archived products |
| POST | /api/v1/products | Create a product with zero opening stock |
| GET | /api/v1/products/{id} | Product details (including archived) |
| PATCH | /api/v1/products/{id} | Update metadata with expected_version |
| DELETE | /api/v1/products/{id}?expected_version=3 | Archive active, zero-stock product |
| GET | /api/v1/products/{id}/stock-movements | Paginated stock history |
| POST | /api/v1/products/{id}/stock-movements | Receive or issue stock atomically |

All requests require Authorization: Bearer YOUR_LOCAL_TOKEN and Accept: application/json. JSON mutations require Content-Type: application/json.

## Example workflow

```sh
# Create a product (initial version 1)
curl -i -X POST http://127.0.0.1:8000/api/v1/products \
  -H "Authorization: Bearer YOUR_LOCAL_TOKEN" -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"sku":"P-100","name":"Demo desk","category":"Furniture","price_cents":25000}'

# Substitute the returned data.id
curl -i -X POST http://127.0.0.1:8000/api/v1/products/1/stock-movements \
  -H "Authorization: Bearer YOUR_LOCAL_TOKEN" -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"delta":5,"reason":"Opening delivery","expected_version":1}'
```

A positive delta receives stock; a negative delta issues it. Product version increments on each change. Repeating the same expected version fails with 409; the client must reload instead of blindly replaying a stale mutation. Price is represented in integer cents and all stock adjustments use the ledger. Archive preserves history and requires stock to be zero.

Status codes: 200 read/update, 201 creation, 204 archive, 401 unauthorized, 404 missing, 409 business/version conflict, 422 validation. The Laravel response envelope uses the framework's validation error format.

[OpenAPI 3.0 specification](inventory-openapi.json) can be imported into an API client. Run `php artisan migrate` and `composer test`.

Production limitations: single shared demo token, no tenant isolation, role permissions, request rate limits, TLS, real inventory synchronization, or load tests. Use fictional data only. The version check preserves consistency but clients must handle database-busy failures in multi-writer environments.
