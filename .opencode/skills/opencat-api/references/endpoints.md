# OpenCat API — справочник методов

База: `<site_url>/api`. Авторизация: `Authorization: Bearer <токен>` или `X-API-Key: <токен>`.
Тело запроса: JSON (`Content-Type: application/json`) или form-data.
Ответ: `{"ok":true,...}` / `{"ok":false,"error":"..."}`.

## GET /api

Список методов и прав. Токен не нужен. Полезно для самопроверки интеграции.

## GET /api/ping

```json
{"ok": true, "time": "2026-12-02 12:00:00", "version": "1.5.0"}
```

## Товары

### GET /api/products

Параметры: `category_id` (включая подразделы), `q` (поиск по названию),
`page` (с 1), `per` (по умолчанию 50, максимум 200).

```json
{"ok": true, "total": 36, "page": 1, "per": 50,
 "items": [{"id": 5, "title": "Ящик", "slug": "yashchik", "sku": "DA151515",
            "price": 250, "category_id": 3, "is_active": 1,
            "is_hit": 1, "is_new": 0, "is_featured": 1, "sort": 1,
            "images": ["20260101-a.jpg"], "image_urls": ["https://site.ru/uploads/20260101-a.jpg"],
            "short_description": "15×15×15 см"}]}
```

### GET /api/products/{id}

То же плюс `description`, `seo_title`, `seo_description`, `url`, `params`
(значения характеристик: `{"material":"Фанера","size":"15"}`).

### POST /api/products

Обязательно: `title`. Остальное необязательно.

| Поле | Тип | Значение по умолчанию |
|---|---|---|
| `title` | строка | — (обязательно) |
| `slug` | строка | транслит из `title`, уникализируется |
| `category_id` | int | 0 |
| `sku` | строка | пусто |
| `price` | число | 0 (на витрине не выводится) |
| `short_description` | строка | пусто |
| `description` | HTML | пусто (очищается) |
| `images` | массив имён/путей | `[]` |
| `seo_title`, `seo_description` | строка | пусто |
| `is_active` | 0/1 | 1 |
| `is_hit`, `is_new`, `is_featured` | 0/1 | 0 |
| `sort` | int | 0 |

Ответ: `{"ok":true,"id":42,"slug":"...","url":"https://site.ru/catalog/..."}`

### PATCH /api/products/{id}

Меняются только переданные поля. `images` заменяет список целиком.
`slug` можно не передавать.

### DELETE /api/products/{id}

Удаляет товар, его варианты и значения характеристик; файлы картинок из
`uploads` удаляются с диска.

## Разделы

### GET /api/categories

Дерево: у каждого узла `children`. `?flat=1` — плоский список.

Поля: `id`, `parent_id`, `title`, `slug`, `is_active`, `sort`, `image`,
`url`, `description`, `seo_title`, `seo_description`.

### POST /api/categories

`title` (обязательно), `parent_id`, `slug`, `description`, `seo_title`,
`seo_description`, `image`, `sort`, `is_active`.

### PATCH /api/categories/{id}

Любое из полей выше. Смена `parent_id` переносит раздел.

### DELETE /api/categories/{id}

Только пустой раздел. Иначе `409` с числом товаров и подразделов.

## Страницы и новости

`/api/pages` и `/api/news` — одинаковый набор операций.

Страницы: `title`, `slug`, `content` (HTML), `seo_title`, `seo_description`,
`is_active`, `in_menu`, `sort`.

Новости: те же плюс `published_at` (`YYYY-MM-DD HH:MM:SS`).

`GET` без id отдаёт список (`id`, `title`, `slug`, `is_active`, `url`).
`GET /{id}` — всю запись.

## Настройки

### GET /api/settings

```json
{"ok": true, "settings": {"site_name": "...", "site_url": "...",
 "phone": "...", "email": "...", "notify_email": "...", "currency": "₽",
 "per_page": "12", "cache_enabled": "1", "theme": "boxes_black", ...}}
```

### PATCH /api/settings

Меняются только известные ключи:

`site_name`, `site_url`, `phone`, `email`, `address`, `worktime`,
`notify_email`, `currency`, `currency_code`, `per_page`, `cache_ttl`,
`home_title`, `home_text`, `meta_title_tpl`, `meta_desc_default`, `theme`,
`head_code`, `robots_extra`, `mail_transport`, `mail_from`, `smtp_host`,
`smtp_port`, `smtp_user`, `smtp_pass`, `smtp_secure`,
`cache_enabled`, `filter_enabled`.

Ответ: `{"ok":true,"changed":["phone"]}`.

## Изображения

### GET /api/media

```json
{"ok": true, "count": 12,
 "items": [{"name": "20260101-abc.jpg", "size": 79339,
            "url": "https://site.ru/uploads/20260101-abc.jpg"}]}
```

### POST /api/media

Два способа:

1. multipart: поле `file` (JPG, PNG, GIF, WebP до 20 МБ).
2. JSON: `image_base64` — data URL или чистый base64.

Необязательное поле `product_id` — сразу привязать картинку к товару.

```json
{"ok": true, "name": "20260101-abc.jpg",
 "url": "https://site.ru/uploads/20260101-abc.jpg",
 "thumb_url": "https://site.ru/uploads/th/20260101-abc.jpg",
 "attached_to": 42}
```

Сервер сам ужимает до 1600 px, делает миниатюру 400 px и WebP-копию.

### DELETE /api/media?name=20260101-abc.jpg

Удаляет основной файл, миниатюру и WebP. Работает только внутри `uploads`.

## Заказы и сообщения (право `admin`)

`GET /api/orders?page=&per=` и `GET /api/messages?page=&per=` — только чтение,
по 50 записей на страницу. Содержат персональные данные клиентов: не
выгружайте их без необходимости и не передавайте третьим лицам.

## Ограничения

- 600 запросов в минуту на токен (`429` при превышении).
- `per` не больше 200.
- HTML очищается тем же фильтром, что и в админке.
- После изменений кэш страниц очищается автоматически.
