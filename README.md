<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Translation API

This project includes an API-driven translation service with locale-aware content, contextual tags, search, and JSON export for frontend apps.

### Endpoints

| Method | Endpoint | Purpose |
| --- | --- | --- |
| `POST` | `/api/auth/register` | Create user and return Sanctum token |
| `POST` | `/api/auth/login` | Login and return Sanctum token |
| `POST` | `/api/auth/logout` | Revoke current access token |
| `GET` | `/api/user` | Return authenticated user |
| `POST` | `/api/translations` | Create a translation key with tags and locale values |
| `PUT` | `/api/translations/{id}` | Update key, tags, and/or locale values |
| `GET` | `/api/translations/{id}` | View a single translation entry |
| `GET` | `/api/translations` | List translations (supports filters) |
| `GET` | `/api/translations/search` | Search translations by key, tag, content, locale, or `q` |
| `GET` | `/api/translations/export/json` | Export JSON payload for frontend translation loading |

### Request payload examples

Auth register body:

```json
{
  "name": "API User",
  "email": "api@example.com",
  "password": "password123",
  "password_confirmation": "password123"
}
```

Create/update body:

```json
{
  "key": "welcome.message",
  "tags": ["web", "mobile"],
  "translations": {
    "en": "Welcome",
    "fr": "Bienvenue",
    "es": "Bienvenido"
  }
}
```

Search examples:

- `/api/translations/search?tag=mobile`
- `/api/translations/search?key=welcome`
- `/api/translations/search?content=Bien`
- `/api/translations/search?q=welcome`

Export examples:

- `/api/translations/export/json?locale=en` (returns key-value pairs for one locale)
- `/api/translations/export/json` (returns all locales grouped by locale key)

The export endpoint always reads directly from current database values and sends `no-store` cache headers so each request returns the latest translations.

### Authentication

Translation endpoints are protected by Sanctum token authentication. Pass the token in the `Authorization` header:

```text
Authorization: Bearer <access_token>
```

### Bulk translation seeding

Queue-based bulk seeding is available through both artisan command and database seeder:

- Command: `php artisan translations:seed-load --total=100000 --chunk=1000 --queue=default`
- Seeder: `php artisan db:seed` (uses `TranslationBulkSeeder`)

Seeder behavior can be configured with:

- `TRANSLATION_SEED_TOTAL` (default: `100000`)
- `TRANSLATION_SEED_CHUNK` (default: `1000`)
- `TRANSLATION_SEED_PREFIX` (default: `loadtest`)
- `TRANSLATION_SEED_QUEUE` (default: `default`)
- `TRANSLATION_SEED_LOCALES` (default: `en,fr,es`)
- `TRANSLATION_SEED_TAGS` (default: `web,mobile,desktop`)

### Docker setup

The repository includes `Dockerfile` and `docker-compose.yml` tailored for this API + queue worker + MySQL setup.

1. Copy environment file and set values (especially `APP_KEY`, DB credentials, and optional CDN values):
   - `php -r "file_exists('.env') || copy('.env.example', '.env');"`
2. Build and start containers:
   - `docker compose up -d --build`
3. Generate app key (first run) and run migrations:
   - `docker compose exec app php artisan key:generate --force`
   - `docker compose exec app php artisan migrate --force`

Default Docker DB settings are `DB_DATABASE=tms`, `DB_USERNAME=tms`, `DB_PASSWORD=secret`, and `DB_ROOT_PASSWORD=rootsecret` (override in `.env` as needed).

Services:

- `app` (`http://localhost:8000` by default)
- `queue` (runs `php artisan queue:work`)
- `db` (MySQL 8.4)

### Local setup (without Docker)

1. Install dependencies:
   - `composer install`
   - `npm install`
2. Prepare environment:
   - `php -r "file_exists('.env') || copy('.env.example', '.env');"`
   - `php artisan key:generate`
3. Prepare database:
   - `php artisan migrate`
4. Start development services:
   - `composer run dev`
5. Run tests:
   - `composer test`

### CDN support

CDN support is enabled through environment variables:

- `ASSET_URL`: Base CDN URL used by Laravel `asset()` and public disk URLs
- `VITE_ASSET_URL`: Base CDN URL used by Vite build output (`/build/*`)
- `CORS_ALLOWED_ORIGINS`: Comma-separated origins allowed to call API endpoints

Examples:

- `ASSET_URL=https://cdn.example.com`
- `VITE_ASSET_URL=https://cdn.example.com`
- `CORS_ALLOWED_ORIGINS=https://cdn.example.com,https://app.example.com`

With these values set, generated asset/storage URLs can be served from your CDN instead of the app origin.

## Design choices

- **Service-layer business logic**: translation write/query and bulk dispatch logic live in dedicated services to keep controllers thin and make unit testing straightforward.
- **Queue-first bulk seeding**: large translation generation is dispatched in chunks to avoid long blocking requests and to support horizontal worker scaling.
- **Normalized filters and payloads**: locales/tags are normalized (trim/lowercase/unique) for predictable search and cleaner data consistency.
- **Always-fresh export responses**: export responses are marked `no-store` to avoid stale translation payloads on clients/CDNs when immediate consistency is required.
- **Config-driven CDN integration**: `ASSET_URL`, `VITE_ASSET_URL`, and CORS settings keep CDN behavior environment-driven without code changes.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework. You can also check out [Laravel Learn](https://laravel.com/learn), where you will be guided through building a modern Laravel application.

If you don't feel like reading, [Laracasts](https://laracasts.com) can help. Laracasts contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

## Laravel Sponsors

We would like to extend our thanks to the following sponsors for funding Laravel development. If you are interested in becoming a sponsor, please visit the [Laravel Partners program](https://partners.laravel.com).

### Premium Partners

- **[Vehikl](https://vehikl.com)**
- **[Tighten Co.](https://tighten.co)**
- **[Kirschbaum Development Group](https://kirschbaumdevelopment.com)**
- **[64 Robots](https://64robots.com)**
- **[Curotec](https://www.curotec.com/services/technologies/laravel)**
- **[DevSquad](https://devsquad.com/hire-laravel-developers)**
- **[Redberry](https://redberry.international/laravel-development)**
- **[Active Logic](https://activelogic.com)**

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
