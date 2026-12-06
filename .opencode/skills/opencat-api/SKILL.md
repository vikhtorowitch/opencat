---
name: OpenCat API
description: Manage content on an OpenCat site over HTTP API — products, categories, pages, news, settings, uploading and deleting images. Use when you need to add, edit or remove content on an OpenCat site, upload product photos, change site settings, or write a script or agent that does these tasks.
---

# OpenCat API

The API gives external control over an OpenCat site: catalog, pages, news,
settings and images. It works over HTTP and answers in JSON.

## Before you start

1. Confirm the site address (`site_url`) — it is also the API base: `<site>/api`.
2. Make sure you have a token. Tokens are created only in the admin panel:
   **"API для агентов"** (API for agents) → "Новый токен" → pick scopes.
   The key itself is shown once, right after creation.
3. Never ask for the admin password and never try to bypass the token.

If there is no token, ask the site owner to create one with the minimum
required scopes and pass you the key. Do not suggest "disabling the check".

## Token scopes

| Scope | Grants |
|---|---|
| `read` | reading catalog, pages, news |
| `write` | creating, updating, deleting content |
| `media` | uploading and deleting images |
| `settings` | reading and changing site settings |
| `admin` | orders and messages (personal data) |

Typical product work needs `read` + `write` + `media`.

## Requests

```bash
# auth header (alternative: X-API-Key: <token>)
curl -H "Authorization: Bearer $TOKEN" https://site.ru/api/ping

# JSON body
curl -X POST https://site.ru/api/products \
  -H "Authorization: Bearer $TOKEN" -H "Content-Type: application/json" \
  -d '{"title":"Box 20×20","category_id":1,"price":450}'
```

- `GET /api` — the list of all methods, served **without a token**. Start here
  when unsure which fields exist.
- Success: `{"ok":true, ...}`. Error: `{"ok":false,"error":"..."}`.
- Codes: `401` missing/bad token, `403` scope not allowed, `404` not found,
  `405` method not supported, `409` conflict (e.g. category not empty),
  `429` rate limit (600 requests per minute per token).

## Endpoints

| Method | Purpose |
|---|---|
| `GET /api/products?category_id=&q=&page=&per=` | list products |
| `GET /api/products/{id}` | product with its parameters |
| `POST /api/products` | create a product |
| `PATCH /api/products/{id}` | update a product (also `params`: code → value) |
| `DELETE /api/products/{id}` | delete a product |
| `GET /api/params?category_id=` | product parameters of a category |
| `POST /api/params` | create a parameter |
| `GET/PATCH/DELETE /api/params/{id}` | parameter by id |
| `GET /api/categories` | category tree (`?flat=1` for a flat list) |
| `POST/PATCH/DELETE /api/categories[/{id}]` | categories |
| `GET/POST/PATCH/DELETE /api/pages[/{id}]` | site pages |
| `GET/POST/PATCH/DELETE /api/news[/{id}]` | news |
| `GET/PATCH /api/settings` | site settings |
| `GET/POST/DELETE /api/media` | images |
| `GET /api/orders`, `GET /api/messages` | orders and messages (scope `admin`) |

Full field lists and parameters: `references/endpoints.md`.

## Common tasks

### Create a product with a photo

```bash
# 1. find the category
curl -H "Authorization: Bearer $TOKEN" "https://site.ru/api/categories?flat=1"

# 2. create the product
curl -X POST https://site.ru/api/products \
  -H "Authorization: Bearer $TOKEN" -H "Content-Type: application/json" \
  -d '{"title":"Box «Country» 15×15","category_id":3,"sku":"DA151515",
       "price":250,"short_description":"15×15×15 cm, plywood",
       "description":"<p>Description</p>","images":[]}'

# 3. upload a photo and attach it to the product (id from the response above)
curl -X POST https://site.ru/api/media \
  -H "Authorization: Bearer $TOKEN" \
  -F "file=@photo.jpg" -F "product_id=42"
```

You can also send the image as base64:

```json
{"image_base64": "data:image/jpeg;base64,...", "product_id": 42}
```

### Replace a product's photos

`PATCH /api/products/{id}` with `images` replaces the list **entirely**:

```bash
curl -X PATCH https://site.ru/api/products/42 \
  -H "Authorization: Bearer $TOKEN" -H "Content-Type: application/json" \
  -d '{"images":["20260101-abc.jpg","20260102-def.jpg"]}'
```

File names come from the `POST /api/media` response (`name` field), or use
`assets/…` paths.

### Set product parameters

Parameters belong to a category. Create them once, then set values per product
by code (or by parameter id):

```bash
# 1. see the parameters of a category
curl -H "Authorization: Bearer $TOKEN" \
  "https://site.ru/api/params?category_id=3"

# 2. create a parameter if it does not exist yet
curl -X POST https://site.ru/api/params \
  -H "Authorization: Bearer $TOKEN" -H "Content-Type: application/json" \
  -d '{"category_id":3,"name":"Партия","code":"partiya","type":"number","unit":"шт","in_card":0}'

# 3. set values for a product
curl -X PATCH https://site.ru/api/products/42 \
  -H "Authorization: Bearer $TOKEN" -H "Content-Type: application/json" \
  -d '{"params":{"partiya":"20","srok":"3"}}'
```

- An empty value (`""`) removes the parameter from the product.
- `params_clear: true` removes all values of the product.
- A code that does not exist in the product's category chain returns `422`.
- `type` is one of `number`, `string`, `bool`, `list` (for `list` pass
  `options` as an array).

### Change settings
```bash
curl -X PATCH https://site.ru/api/settings \
  -H "Authorization: Bearer $TOKEN" -H "Content-Type: application/json" \
  -d '{"phone":"+7 900 000-00-00","notify_email":"shop@site.ru"}'
```

Only known keys are changed; unknown ones are silently ignored — compare with
`GET /api/settings`.

## Safety rules

- **Never delete content without explicit permission.** `DELETE` is
  irreversible: a product is removed together with its variants and parameter
  values, and image files are removed from disk.
- Before bulk changes, ask the owner to make a backup (admin → "Бэкап"), or
  read the current state via `GET` first.
- Never publish the token in logs, commits or chat. If it leaks, ask to revoke
  it in the admin panel and create a new one.
- Pages are cached; the cache is cleared automatically after changes, but a
  refresh may take a few seconds.
- HTML in `description` and `content` is sanitized on the server: scripts and
  dangerous attributes are stripped. That is expected — do not try to sneak
  them through.

## Troubleshooting

| Symptom | Cause and fix |
|---|---|
| `401` "Нужен токен" | the `Authorization: Bearer …` header was not sent |
| `401` "Неверный или отозванный токен" | token deleted or revoked — get a new one from the admin panel |
| `403` "Токену не разрешено: …" | the token lacks that scope; ask to add it |
| `404` "Неизвестный метод" | check the path against `GET /api` |
| `409` "Раздел не пуст" | move or delete products and subcategories first |
| `429` | rate limit hit, wait a minute |
| Empty list | check `category_id` and product `is_active` |
