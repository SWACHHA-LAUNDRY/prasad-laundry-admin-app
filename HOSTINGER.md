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

Laravel 12 needs **PHP 8.2+**. In hPanel: **Advanced → PHP Configuration → 8.2 or 8.3 or 8.4**.

`composer.lock` is generated with `platform.php = 8.2.28` so Hostinger Git deploy’s `composer install` works even when the build PHP is 8.2/8.3 (Symfony 7, not Symfony 8).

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

4. Create tables (pick one):

**A) No SSH — web installer**
1. In `.env` set a secret, e.g. `INSTALL_TOKEN=my-long-random-secret`
2. Open `https://api.yourdomain.com/install`
3. Paste the same token → click **Create tables & seed**
4. Page locks after success (`storage/app/INSTALLED`). Remove `INSTALL_TOKEN` from `.env` when done.

**B) SSH (once):**

```bash
php artisan key:generate
php artisan migrate --force
php artisan db:seed --force
php artisan storage:link
```

Tables are **not** auto-created — run installer or `migrate` once.

**Later updates (new migrations after deploy):** Admin app → **Server health** → *Apply pending table updates*  
(API: `GET/POST /api/v1/admin/server-health` — runs `migrate --force` only; never wipes data.)

5. Cron every minute: `php /home/USER/path/to/artisan schedule:run`

## Assets that must NOT be wiped on deploy

| Keep forever on API server | Why |
|----------------------------|-----|
| `storage/app/public/` (uploads) | Brand logos, favicon, weight photos, item images |
| `storage/` logs/cache/sessions | Runtime |
| `.env` | Secrets |
| MySQL database | All business + website settings |

Admin-uploaded logos/photos are **not** in the Next.js project. They are stored under Laravel `storage/app/public/uploads` and linked via `public/storage` (`php artisan storage:link`).

**Deploy Laravel carefully:** replace `app/`, `routes/`, `vendor` (via composer), etc. — do **not** delete `storage/app/public` or re-upload an empty `storage` folder from git (uploads are gitignored).

Default logos inside `prasad-laundry-web/public/` are only fallbacks; once Brand URLs are set in Admin Settings, the live app uses storage URLs and UI redeploys will not replace those.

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

## PWA + Android (rider push / GPS)

- Web PWA checklist: `prasad-laundry-web/HOSTINGER_PWA.md`
- Capacitor Android shell: `prasad-laundry-android/` (Play internal: `PLAY_INTERNAL.md`)
- After migrate, set optional `FCM_SERVER_KEY` in `.env` for push when admin assigns a rider
- Endpoints: `POST /api/v1/devices/register`, `POST /api/v1/rider/location`, `GET /api/v1/admin/rider-locations`

## Repos

| Keep | Role |
|------|------|
| `prasad-laundry-admin-app` | API + DB |
| `prasad-laundry-web` | UI / PWA (all three roles) |
| `prasad-laundry-android` | Thin Capacitor shell (FCM + GPS) |

Do **not** deploy old `prasad-laundry-client-app` / `prasad-laundry-rider-app`.

## Default logins (change after deploy)

| Role | Email | Password |
|------|-------|----------|
| Admin | admin@swachha.local | password |
| Rider | rider@swachha.local | password |
| Client | client@swachha.local | password |
