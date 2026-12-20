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

1. Create MySQL database + user in hPanel (**Databases → MySQL**). Copy the **exact** name/user Hostinger shows (often prefixed, e.g. `u123456789_laundry`).
2. Upload / Git-deploy Laravel project; document root = **`public/`** (folder that has `index.php` + `.htaccess`).
3. Keep / restore `public/.htaccess` from the repo. Hostinger sometimes overwrites it — if `/api/v1/health` becomes a Hostinger “Page Does Not Exist” HTML page, put the Laravel `.htaccess` back in `public/`.
4. `.env` is **not** in git (good). Create it once on the server and do **not** delete it on redeploy:

```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://laundry.xcelrate.in
APP_KEY=base64:...   # required, must stay set
DB_CONNECTION=mysql
DB_HOST=localhost
DB_PORT=3306
DB_DATABASE=uXXXX_your_db_name
DB_USERNAME=uXXXX_your_db_user
DB_PASSWORD=your_mysql_password
FRONTEND_URL=https://app.laundry.xcelrate.in
RIDER_URL=https://app.laundry.xcelrate.in
SANCTUM_STATEFUL_DOMAINS=app.laundry.xcelrate.in,laundry.xcelrate.in
QUEUE_CONNECTION=database
FILESYSTEM_DISK=public
INSTALL_TOKEN=long-random-secret
```

### If health says `Database connection failed`
- Use **`DB_HOST=localhost`** on Hostinger (preferred over `127.0.0.1`).
- `DB_DATABASE` / `DB_USERNAME` must match hPanel **exactly** (including `u…_` prefix).
- Password: reset in hPanel if unsure; no spaces/quotes around values in `.env`.
- After editing `.env`, clear cache if present: delete `bootstrap/cache/config.php` or run `php artisan config:clear`.
- Recheck: `https://laundry.xcelrate.in/api/v1/health` → `"connected": true`.

5. Create tables (pick one):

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

6. Cron every minute: `php /home/USER/path/to/artisan schedule:run`

### `public/.htaccess` (must stay this shape)

Git tracks `public/.htaccess`. If deploy overwrites it, restore from GitHub or paste the file from the repo. Without rewrite rules, `/api/v1/health` shows Hostinger’s HTML 404 even though Laravel is installed.

## Assets / files on deploy (read this)

### Git tracks these (safe to redeploy — restores correct files)

| File | Why tracked |
|------|-------------|
| `public/.htaccess` | Laravel rewrite rules. Hostinger may overwrite with a bad default — **redeploy restores the good one from git**. Do **not** remove it from the repo. |
| `public/index.php` | Front controller |

### Git ignores these (live only on server — never wipe)

| Path | Why |
|------|-----|
| `.env` | Secrets / DB / `APP_KEY` |
| `storage/app/public/uploads/**` | Brand logos, favicon, weight photos, item images |
| `storage/logs/**`, cache, sessions | Runtime |
| `public/storage` | Symlink only (`php artisan storage:link`) |
| MySQL database | All business + website settings |

Uploads are stored by the API in **`storage/app/public/uploads`**, not inside Next.js. URLs are `/storage/uploads/...` via the symlink.

### Hostinger Git deploy settings

In the deploy panel, turn **OFF** options like:
- “Delete files that are not in the repository”
- “Clean destination” / full wipe of the folder

Those options **delete uploaded images** and can remove `.env`.

If you must clean: redeploy code only, then confirm `storage/app/public/uploads` and `.env` still exist. Re-run `php artisan storage:link` if `/storage/...` images 404.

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
| Admin | admin@swachhalaundry.com | password |
| Rider | rider@swachhalaundry.com | password |
| Client | client@swachhalaundry.com | password |
