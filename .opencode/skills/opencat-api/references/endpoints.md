# OpenCat API — endpoint reference

Base: `<site_url>/api`. Auth: `Authorization: Bearer <token>` or `X-API-Key: <token>`.
Request body: JSON (`Content-Type: application/json`) or form-data.
Response: `{"ok":true,...}` / `{"ok":false,"error":"..."}`.

## GET /api

Lists methods and scopes. No token required. Handy for self-checking an
integration.

## GET /api/ping

```json
{"ok": true, "time": "2026-12-03 12:00:00", "version": "1.5.0"}
```

## Products

### GET /api/products

Parameters: `category_id` (includes subcategories), `q` (title search),
`page` (1-based), `per` (default 50, max 200).

```json
{"ok": true, "total": 36, "page": 1, "per": 50,
 "items": [{"id": 5, "title": "Box", "slug": "box", "sku": "DA151515",
            "price": 250, "category_id": 3, "is_active": 1,
            "is_hit": 1, "is_new": 0, "is_featured": 1, "sort": 1,
            "images": ["20260101-a.jpg"], "image_urls": ["https://site.ru/uploads/20260101-a.jpg"],
            "short_description": "15×15×15 cm"}]}
```

### GET /api/products/{id}

Same fields plus `description`, `seo_title`, `seo_description`, `url`,
`params` (parameter values by code: `{"material":"Plywood","size":"15"}`) and
`params_by_id` (the same values keyed by parameter id).

### POST /api/products

Required: `title`. Everything else is optional.

| Field | Type | Default |
|---|---|---|
| `title` | string | — (required) |
| `slug` | string | transliterated from `title`, made unique |
| `category_id` | int | 0 |
| `sku` | string | empty |
| `price` | number | 0 (not shown on the site) |
| `short_description` | string | empty |
| `description` | HTML | empty (sanitized) |
| `images` | array of names/paths | `[]` |
| `seo_title`, `seo_description` | string | empty |
| `is_active` | 0/1 | 1 |
| `is_hit`, `is_new`, `is_featured` | 0/1 | 0 |
| `sort` | int | 0 |

Response: `{"ok":true,"id":42,"slug":"...","url":"https://site.ru/catalog/..."}`

### PATCH /api/products/{id}

Only the fields you send are changed. `images` replaces the list entirely.
`slug` may be omitted. `params` sets parameter values (see Parameters below);
`params_clear: true` removes all of them.

### DELETE /api/products/{id}

Deletes the product, its variants and parameter values; image files in
`uploads` are removed from disk.

## Parameters

### GET /api/params?category_id=

Lists parameters (all, or of one category).

```json
{"ok": true, "count": 2, "items": [
  {"id": 7, "category_id": 3, "name": "Партия", "code": "partiya",
   "type": "number", "unit": "шт", "options": [], "sort": 0,
   "in_filter": 1, "in_card": 1}
]}
```

### POST /api/params

Required: `category_id`, `name`. Optional: `code` (transliterated from the name
and made unique), `type` (`number`, `string`, `bool`, `list`), `unit`,
`options` (array, for `list`), `sort`, `in_filter`, `in_card`.

Response: `{"ok":true,"id":7,"code":"partiya"}`

### PATCH /api/params/{id}

Any of `name`, `code`, `type`, `unit`, `options`, `sort`, `in_filter`, `in_card`.

### DELETE /api/params/{id}

Deletes the parameter and all product values that used it.

### Product parameter values

`POST`/`PATCH /api/products` accept `params` as an object keyed by code or by
parameter id:

```json
{"params": {"partiya": "20", "srok": "3"}}
```

An empty value removes the parameter from the product. A code that is not in the
product's category chain returns `422`.

## Categories

### GET /api/categories

Tree: each node has `children`. `?flat=1` returns a flat list.

Fields: `id`, `parent_id`, `title`, `slug`, `is_active`, `sort`, `image`,
`url`, `description`, `seo_title`, `seo_description`.

### POST /api/categories

`title` (required), `parent_id`, `slug`, `description`, `seo_title`,
`seo_description`, `image`, `sort`, `is_active`.

### PATCH /api/categories/{id}

Any field above. Changing `parent_id` moves the category.

### DELETE /api/categories/{id}

Empty categories only. Otherwise `409` with product and subcategory counts.

## Pages and news

`/api/pages` and `/api/news` expose the same operations.

Pages: `title`, `slug`, `content` (HTML), `seo_title`, `seo_description`,
`is_active`, `in_menu`, `sort`.

News: same plus `published_at` (`YYYY-MM-DD HH:MM:SS`).

`GET` without an id returns a list (`id`, `title`, `slug`, `is_active`, `url`).
`GET /{id}` returns the whole record.

## Settings

### GET /api/settings

```json
{"ok": true, "settings": {"site_name": "...", "site_url": "...",
 "phone": "...", "email": "...", "notify_email": "...", "currency": "₽",
 "per_page": "12", "cache_enabled": "1", "theme": "boxes_black", ...}}
```

### PATCH /api/settings

Only known keys are changed:

`site_name`, `site_url`, `phone`, `email`, `address`, `worktime`,
`notify_email`, `currency`, `currency_code`, `per_page`, `cache_ttl`,
`home_title`, `home_text`, `meta_title_tpl`, `meta_desc_default`, `theme`,
`head_code`, `robots_extra`, `mail_transport`, `mail_from`, `smtp_host`,
`smtp_port`, `smtp_user`, `smtp_pass`, `smtp_secure`,
`cache_enabled`, `filter_enabled`.

Response: `{"ok":true,"changed":["phone"]}`.

## Images

### GET /api/media

```json
{"ok": true, "count": 12,
 "items": [{"name": "20260101-abc.jpg", "size": 79339,
            "url": "https://site.ru/uploads/20260101-abc.jpg"}]}
```

### POST /api/media

Two ways:

1. multipart: field `file` (JPG, PNG, GIF, WebP up to 20 MB).
2. JSON: `image_base64` — a data URL or plain base64.

Optional `product_id` — attaches the image to a product immediately.

```json
{"ok": true, "name": "20260101-abc.jpg",
 "url": "https://site.ru/uploads/20260101-abc.jpg",
 "thumb_url": "https://site.ru/uploads/th/20260101-abc.jpg",
 "attached_to": 42}
```

The server resizes to 1600 px, builds a 400 px thumbnail and a WebP copy.

### DELETE /api/media?name=20260101-abc.jpg

Removes the main file, the thumbnail and the WebP copy. Works only inside
`uploads`.

## Orders and messages (scope `admin`)

`GET /api/orders?page=&per=` and `GET /api/messages?page=&per=` are read-only,
50 records per page. They contain customers' personal data: do not export it
without need and never pass it to third parties.

## Limits

- 600 requests per minute per token (`429` when exceeded).
- `per` is capped at 200.
- HTML is sanitized with the same filter as the admin panel.
- Page cache is cleared automatically after changes.
