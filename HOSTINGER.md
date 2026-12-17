# SWACHHA Laundry — Hostinger Shared Hosting

## Preferred layout: **subdomain (URL-based)**

Use separate subdomains. This matches the current apps (Next static export has **no** `basePath`).

| Subdomain | Upload | Document root |
|-----------|--------|---------------|
| `api.yourdomain.com` | Laravel `prasad-laundry-admin-app` | folder **`public/`** |
| `app.yourdomain.com` | Next.js `prasad-laundry-web` **`out/`** contents | subdomain root |

Client, rider, and admin are **one** Next app: `/app`, `/rider`, `/admin` after login.

### Path-based install? (`yourdomain.com/laundry/…`)

**Not preferred** for this project. Next static export would need `basePath` (and asset prefixes) rebuilt for that folder. Use subdomains unless you deliberately set `basePath` in `next.config.ts` and rebuild.

---

## PHP (API)

Laravel 12 needs **PHP 8.2+**. In hPanel: **Advanced → PHP Configuration → 8.4**.

## Laravel API steps

1. Create MySQL database + user in hPanel.
2. Upload Laravel project; document root = `public/`.
3. Copy `.env.example` → `.env`:

```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://api.yourdomain.com
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=...
DB_USERNAME=...
DB_PASSWORD=...
FRONTEND_URL=https://app.yourdomain.com
RIDER_URL=https://app.yourdomain.com
SANCTUM_STATEFUL_DOMAINS=app.yourdomain.com,api.yourdomain.com
QUEUE_CONNECTION=database
FILESYSTEM_DISK=public
```

4. SSH (once):

```bash
php artisan key:generate
php artisan migrate --force
php artisan db:seed --force
php artisan storage:link
```

Tables are **not** auto-created — `migrate` is required.

5. Cron every minute: `php /home/USER/path/to/artisan schedule:run`

## Next.js UI steps

On your PC (before upload):

```env
# .env.local / CI env
NEXT_PUBLIC_API_BASE_URL=https://api.yourdomain.com/api/v1
```

```bash
cd prasad-laundry-web
npm ci
npm run build
```

Upload everything inside `out/` to `app.yourdomain.com`.

Add SPA fallback `.htaccess` in the UI root if pretty routes 404:

```apache
Options -MultiViews
RewriteEngine On
RewriteCond %{REQUEST_FILENAME} !-f
RewriteRule ^ index.html [QSA,L]
```

## Repos

| Keep | Role |
|------|------|
| `prasad-laundry-admin-app` | API + DB |
| `prasad-laundry-web` | UI (all three roles) |

Do **not** deploy old `prasad-laundry-client-app` / `prasad-laundry-rider-app`.

## Default logins (change after deploy)

| Role | Email | Password |
|------|-------|----------|
| Admin | admin@swachha.local | password |
| Rider | rider@swachha.local | password |
| Client | client@swachha.local | password |
